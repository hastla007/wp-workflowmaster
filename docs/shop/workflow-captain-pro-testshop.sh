#!/bin/bash
# Draft (docs/SHOP-ENTWURF.md): creates the WooCommerce product of Workflow Captain Pro with the three yearly plans and
# maps them to the license catalog of WP License Captain (wp-license) in a TEST shop. Not shipped (/docs is
# export-ignore). Not for the live shop before the open decisions in docs/SHOP-ENTWURF.md are made.
#
#   WP="wp --path=/srv/test-shop" WP_USER=admin docs/shop/workflow-captain-pro-testshop.sh
#
# Variables:
#   WP       WP-CLI command with --path (default: wp)
#   WP_USER  administrator login for the WooCommerce CLI (default: admin)
#   STATUS   status of the new product: draft (default; cannot be bought), private or publish
#
# What it does, in this order (stops at the first error):
#   1. checks: WooCommerce and wp-license active, shop currency EUR, prices entered without tax (net, E9),
#      no product with the SKU WCP or WCP-* yet (it never changes an existing product);
#   2. creates one variable, virtual product "Workflow Captain Pro" (SKU WCP) with the attribute "Tarif" and three
#      variations Single/Business/Agency (SKU WCP-SINGLE/-BUSINESS/-AGENCY, regular price 129.00/229.00/399.00);
#   3. imports the plan mapping through the license catalog CSV of wp-license (docs/CATALOG-CSV.md there):
#      product key workflow-captain-pro, plans single/business/agency, year, 1/5/25 live sites,
#      support standard in every plan (owner 08.12.2026), the same eight workflow.* entitlements
#      in every plan (no workflow.branding at launch);
#   4. prints the three plans as wp-license stored them.
# It changes no tax, currency, checkout or renewal setting.
set -euo pipefail

WP=${WP:-wp}
WP_USER=${WP_USER:-admin}
STATUS=${STATUS:-draft}
ENTITLEMENTS='{"workflow.suite_integrations":true,"workflow.webhooks":true,"workflow.event_correlation":true,"workflow.advanced_logic":true,"workflow.recipe_templates":true,"workflow.extended_logs":true,"workflow.custom_connectors":true,"workflow.multisite_network":true}'

wp_() { $WP "$@"; } # word splitting of $WP is intended (command with arguments)
die() { echo "ABBRUCH: $*" >&2; exit 1; }

# 1. Checks.
wp_ plugin is-active woocommerce || die "WooCommerce ist nicht aktiv."
wp_ plugin is-active wp-license || die "WP License Captain (wp-license) ist nicht aktiv."
[ "$(wp_ option get woocommerce_currency)" = EUR ] || die "Shop-Währung ist nicht EUR (WooCommerce → Einstellungen → Allgemein)."
[ "$(wp_ option get woocommerce_prices_include_tax)" = no ] || die "Preise werden inkl. Steuer eingegeben; die Beträge sind netto (E9). Einstellung prüfen (Steuerfragen offen, docs/SHOP-ENTWURF.md)."
case "$STATUS" in draft | private | publish) ;; *) die "STATUS muss draft, private oder publish sein." ;; esac
taken=$(wp_ eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = \"_sku\" AND ( meta_value = \"WCP\" OR meta_value LIKE \"WCP-%\" )" );')
[ "$taken" = 0 ] || die "Es gibt schon Produkte mit der SKU WCP oder WCP-* ($taken). Nichts geändert."

# 2. Product and variations.
pid=$(wp_ wc product create --user="$WP_USER" --porcelain \
	--name="Workflow Captain Pro" --type=variable --status="$STATUS" --virtual=true --sku=WCP \
	--short_description="Pro-Add-on für Workflow Captain. Alle Tarife mit denselben Pro-Funktionen; Laufzeit ein Jahr." \
	--attributes='[{"name":"Tarif","variation":true,"visible":true,"options":["Single","Business","Agency"]}]')
echo "Produkt angelegt: $pid"
declare -A vid
for row in "Single:WCP-SINGLE:129.00" "Business:WCP-BUSINESS:229.00" "Agency:WCP-AGENCY:399.00"; do
	IFS=: read -r name sku price <<< "$row"
	vid[$name]=$(wp_ wc product_variation create "$pid" --user="$WP_USER" --porcelain \
		--sku="$sku" --regular_price="$price" --virtual=true \
		--attributes="[{\"name\":\"Tarif\",\"option\":\"$name\"}]")
	echo "Variante $name angelegt: ${vid[$name]} ($sku, $price EUR netto)"
done

# 3. Plan mapping through the catalog CSV of wp-license (prices come from the WooCommerce product).
csv=$(mktemp --suffix=.csv)
trap 'rm -f "$csv"' EXIT
json_csv=${ENTITLEMENTS//\"/\"\"}
{
	echo 'product_id,variation_id,sku,product_key,plan_key,billing_interval,live_site_limit,support_level,entitlements_json'
	echo "$pid,${vid[Single]},WCP-SINGLE,workflow-captain-pro,single,year,1,standard,\"$json_csv\""
	echo "$pid,${vid[Business]},WCP-BUSINESS,workflow-captain-pro,business,year,5,standard,\"$json_csv\""
	echo "$pid,${vid[Agency]},WCP-AGENCY,workflow-captain-pro,agency,year,25,standard,\"$json_csv\""
} > "$csv"
# The file lies on the machine WP-CLI runs on (mktemp path, no quotes in it).
result=$(wp_ eval --user="$WP_USER" "echo wp_json_encode( \\WPLC\\Admin\\CatalogCsv::import_file( '$csv' ) );")
echo "CSV-Import: $result"
case "$result" in *'"imported":3,"failed":0'*) ;; *) die "Import nicht vollständig (siehe oben)." ;; esac

# 4. What wp-license stored (table wplc_plans).
wp_ eval '
global $wpdb;
$t = \WPLC\Infrastructure\Database\Schema::table_names()["plans"];
foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE product_key = %s AND active = 1 ORDER BY live_site_limit", "workflow-captain-pro" ), ARRAY_A ) as $p ) {
	$e = (array) json_decode( (string) $p["entitlements_json"], true );
	printf( "%s: Variante %d, %s, %s %s, %d Website(s), Support %s, Rechte: %s\n", $p["plan_key"], $p["woocommerce_variation_id"], $p["billing_interval"], number_format( (int) $p["price_minor"] / 10 ** (int) $p["price_decimals"], 2, ".", "" ), $p["currency"], $p["live_site_limit"], $p["support_level"], implode( " ", array_keys( array_filter( $e, static fn( $v ) => true === $v ) ) ) );
}'
echo "Fertig. Produkt $pid ist im Status \"$STATUS\"."

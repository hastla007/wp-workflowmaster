#!/bin/bash
# Update download of Workflow Captain Pro over real HTTPS against a local shop (WF-INT-18 "Update-Download über
# HTTPS", TODO "Lizenzclient/Updater und beide ZIPs"). Not shipped (/bin is export-ignore).
#
# What it builds, all below $E2E_HTTPS_ROOT (default /tmp/wfc-e2e-https), and removes again at the end:
#   - a test CA and server certificates for shop.test (openssl): valid, untrusted (self-signed), wrong host, expired;
#   - the shop: WordPress + WooCommerce + WP License Captain (ZIP from its own bin/build-zip.sh), home
#     https://shop.test, served by "php -S" on 127.0.0.1:8190 behind a TLS front (socat OPENSSL-LISTEN on
#     127.0.0.1:443); shop.test -> 127.0.0.1 in /etc/hosts while the run lasts;
#   - the client: WordPress with Workflow Captain (git archive of this checkout) and Workflow Captain Pro 0.1.0 (ZIP
#     from build/build.php of a fresh clone of captain-pro), "php -S" on 127.0.0.1:8191. The client trusts the test CA
#     for shop.test only (mu-plugin https/e2e-https-client.php); TLS verification is never switched off.
#   - databases wp_https_shop and wp_https_client (MariaDB root over the socket, user wp/wp as bin/e2e/setup.sh).
#
# Then: purchase, activation over HTTPS, releases 0.1.1/0.1.2 published in the shop (wp wplc release create), the
# real WordPress update check, `wp plugin update` (one-time link, SHA-256 of the signed answer), invalid certificates
# (must fail closed), expired license (no download), renewal and the update through the admin (admin-ajax.php).
# After every failed update (invalid certificates, changed package) the update offer must stay: the updater cache is
# unchanged, within its offer_until, and WordPress shows 0.1.2 again without asking the shop (license client >= 2.5.1,
# wp-license PR 74). After every successful update the cache is cleared and no stale offer remains.
#
#   bin/e2e/https-update.sh                 E2E_KEEP=1 keeps sites, servers and databases for a look afterwards
#   E2E_PRO_SRC / E2E_LICENSE_SRC           git URL or local path to clone (default: GitHub)
#   E2E_PRO_REF / E2E_LICENSE_REF           branch, tag or commit to check out (default: the default branch)
#   E2E_REFRESH_BEFORE_FAIL=auto|0|1        fetch the offer again with the valid certificate before each invalid-
#                                           certificate case. Only needed for license clients before 2.5.1, whose
#                                           Updater::after_upgrade() dropped the update cache also after a failed
#                                           update; "auto" (default) switches it on only for such a client. With it on,
#                                           the h24 checks show that bug (they fail on purpose for an old client).
#   E2E_WP_SRC                              WordPress site to copy core, themes and WooCommerce from
set -uo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
CORE=$(cd "$HERE/../.." && pwd)
ROOT=${E2E_HTTPS_ROOT:-/tmp/wfc-e2e-https}
PHP=${E2E_PHP:-/opt/php85/bin/php}
WPCLI=${E2E_WPCLI:-/home/user/e2e85/wp-cli.phar}
WP_SRC=${E2E_WP_SRC:-/home/user/e2e85/p1}
PRO_SRC=${E2E_PRO_SRC:-https://github.com/hastla007/captain-pro}
LIC_SRC=${E2E_LICENSE_SRC:-https://github.com/hastla007/wp-license}
PRO_REF=${E2E_PRO_REF:-} LIC_REF=${E2E_LICENSE_REF:-}
REFRESH=${E2E_REFRESH_BEFORE_FAIL:-auto}
SHOP_PORT=8190 CLIENT_PORT=8191 TLS_PORT=443 HOST=shop.test
C="$ROOT/ca" LOG="$ROOT/logs" ZIP="$ROOT/zip" SRC="$ROOT/src" SHOP="$ROOT/shop" CLIENT="$ROOT/client"
export E2E_RESULTS="$LOG/results.jsonl" E2E_STATE="$ROOT/state.json"
# The agent/HTTP proxy of the environment must not see shop.test (it is local); wordpress.org stays offline.
export no_proxy="${no_proxy:+$no_proxy,}$HOST" NO_PROXY="${NO_PROXY:+$NO_PROXY,}$HOST"
export COMPOSER_ALLOW_SUPERUSER=1
HOSTS_MARK="# wfc-e2e-https"
PIDS=()

rec() { "$PHP" -r 'echo json_encode(array("id"=>$argv[1],"name"=>$argv[2],"result"=>$argv[3]==="1"?"PASS":"FAIL","detail"=>mb_substr($argv[4],0,400)), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE), "\n";' "$1" "$2" "$3" "$4" | tee -a "$E2E_RESULTS"; }
# Output filter: wp-cli's own PHP 8.5 deprecations and the warnings of the offline wordpress.org checks are noise here.
q() { grep -v -e '_load_textdomain_just_in_time' -e 'wp-cli.phar/vendor' -e 'wp_version_check()' -e 'wp_update_themes()' -e '^$' || true; }
wshop() { "$PHP" -d memory_limit=1024M "$WPCLI" --allow-root --path="$SHOP" "$@" 2>&1 | q; }
wcli() { "$PHP" -d memory_limit=1024M "$WPCLI" --allow-root --path="$CLIENT" "$@" 2>&1 | q; }

cleanup() {
	[ "${E2E_KEEP:-0}" = 1 ] && { echo "E2E_KEEP=1: servers (${PIDS[*]}), sites and databases kept in $ROOT"; return; }
	for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done
	pkill -f "OPENSSL-LISTEN:$TLS_PORT" 2>/dev/null
	sed -i "/$HOSTS_MARK\$/d" /etc/hosts
	mysql -e "DROP DATABASE IF EXISTS wp_https_shop; DROP DATABASE IF EXISTS wp_https_client;"
	rm -rf "$SHOP" "$CLIENT" "$SRC" "$ZIP/build"
}
trap cleanup EXIT

# Clone of a repository: the default branch shallow, or the named ref ($1 url, $2 ref, $3 directory).
clone() {
	if [ -z "$2" ]; then git clone -q --depth 1 "$1" "$3"; return; fi
	git clone -q "$1" "$3" && git -C "$3" checkout -q "$2"
}
# Requests to the shop logged by the client so far (http_api_debug log of the mu-plugin).
reqs() { [ -f "$LOG/client-http.jsonl" ] && wc -l < "$LOG/client-http.jsonl" || echo 0; }

# TLS front of the shop with one of the certificates ($1 = valid|untrusted|wronghost|expired).
tls() {
	pkill -f "OPENSSL-LISTEN:$TLS_PORT" 2>/dev/null; sleep 0.5
	socat -lf "$LOG/socat-$1.log" "OPENSSL-LISTEN:$TLS_PORT,bind=127.0.0.1,reuseaddr,fork,verify=0,cert=$C/$1.crt,key=$C/$1.key" "TCP:127.0.0.1:$SHOP_PORT" &
	PIDS+=($!)
	for _ in $(seq 1 50); do (exec 3<>/dev/tcp/127.0.0.1/$TLS_PORT) 2>/dev/null && return 0; sleep 0.1; done
	return 1
}

rm -rf "$ROOT" && mkdir -p "$C/newcerts" "$LOG" "$ZIP" "$SRC"
: > "$E2E_RESULTS"; echo '{}' > "$E2E_STATE"
pgrep -x mariadbd >/dev/null || pgrep -x mysqld >/dev/null || { (mysqld_safe --user=mysql >/dev/null 2>&1 &); sleep 5; }
for t in socat openssl git composer "$PHP"; do command -v "$t" >/dev/null || { rec h0 "tool $t available" 0 missing; exit 1; }; done

# ---- 1. Test CA and certificates (openssl) ----------------------------------------------------------------------
cat > "$C/ca.cnf" <<EOF
[ ca ]
default_ca = e2e
[ e2e ]
dir = $C
database = $C/index.txt
new_certs_dir = $C/newcerts
serial = $C/serial
default_md = sha256
policy = any
unique_subject = no
copy_extensions = none
x509_extensions = leaf
[ any ]
commonName = supplied
[ leaf ]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = \$ENV::E2E_SAN
EOF
: > "$C/index.txt"; echo 1000 > "$C/serial"
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$C/ca.key" -out "$C/ca.crt" -days 3 -subj "/CN=Workflow Captain E2E Test CA" \
	-addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" 2>/dev/null
leaf() { # name, host, extra args of "openssl ca"
	local n=$1 h=$2; shift 2
	openssl req -newkey rsa:2048 -nodes -keyout "$C/$n.key" -out "$C/$n.csr" -subj "/CN=$h" 2>/dev/null
	E2E_SAN="DNS:$h" openssl ca -batch -notext -config "$C/ca.cnf" -cert "$C/ca.crt" -keyfile "$C/ca.key" -in "$C/$n.csr" -out "$C/$n.crt" "$@" 2>/dev/null
}
leaf valid "$HOST" -days 2
leaf wronghost other.test -days 2
leaf expired "$HOST" -startdate 20250101000000Z -enddate 20250201000000Z
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$C/untrusted.key" -out "$C/untrusted.crt" -days 2 -subj "/CN=$HOST" -addext "subjectAltName=DNS:$HOST" 2>/dev/null
ok=1; for n in valid wronghost expired untrusted; do [ -s "$C/$n.crt" ] || ok=0; done
rec c1 'test CA and certificates for shop.test created (valid, wrong host, expired, self-signed untrusted)' $ok "$(openssl x509 -in "$C/valid.crt" -noout -subject -issuer -enddate | tr '\n' ' ')"

# ---- 2. ZIPs, each with the build script of its repository in a fresh clone --------------------------------------
git -C "$CORE" archive --format=zip --prefix=workflow-captain/ -o "$ZIP/workflow-captain.zip" HEAD
rec c2 'Workflow Captain: ZIP (git archive of this checkout, export-ignore)' $([ -s "$ZIP/workflow-captain.zip" ] && echo 1 || echo 0) "$(git -C "$CORE" log --oneline -1)"

clone "$LIC_SRC" "$LIC_REF" "$SRC/wp-license"
mkdir -p "$SRC/bin" && ln -sf "$PHP" "$SRC/bin/php" # bin/build-zip.sh runs "php" and composer (PHP 8.5 platform)
(cd "$SRC/wp-license" && PATH="$SRC/bin:$PATH" bash bin/build-zip.sh > "$LOG/build-wp-license.log" 2>&1)
f=$(ls "$SRC/wp-license/dist/"wp-license-captain-*.zip 2>/dev/null | grep -v without | head -1); [ -n "$f" ] && cp "$f" "$ZIP/wp-license.zip"
rec c3 'WP License Captain: ZIP from bin/build-zip.sh' $([ -s "$ZIP/wp-license.zip" ] && echo 1 || echo 0) "$(git -C "$SRC/wp-license" log --oneline -1) $(tail -1 "$LOG/build-wp-license.log")"

clone "$PRO_SRC" "$PRO_REF" "$SRC/captain-pro"
PRO="$SRC/captain-pro/addons/workflow-captain-pro"
# A development build keeps the placeholder host license.example.com in "Update URI"; the updater only takes packages
# from that host. The clone names the test shop instead (header and config, the build checks that both are equal).
# A --release build refuses the test host (.test is a placeholder host), see docs/E2E-SUITE.md.
sed -i 's#https://license.example.com/workflow-captain-pro#https://shop.test/workflow-captain-pro#' "$PRO/workflow-captain-pro.php" "$PRO/config.php"
build_pro() { # version
	sed -i -E "s/^( \* Version: +)[0-9.]+/\1$1/" "$PRO/workflow-captain-pro.php"
	sed -i -E "s/('WORKFLOW_CAPTAIN_PRO_VERSION', ')[0-9.]+'/\1$1'/" "$PRO/config.php"
	sed -i -E "s/^(Stable tag: +)[0-9.]+/\1$1/" "$PRO/readme.txt" 2>/dev/null
	(cd "$SRC/captain-pro" && "$PHP" build/build.php --addon=workflow-captain-pro --out="$ZIP/build" > "$LOG/build-pro-$1.log" 2>&1)
	f=$(ls "$ZIP/build/"workflow-captain-pro-"$1".zip 2>/dev/null | head -1); [ -n "$f" ] && cp "$f" "$ZIP/workflow-captain-pro-$1.zip"
	rec "c4/$1" "Workflow Captain Pro $1: ZIP from build/build.php (development build, Update URI https://shop.test)" $([ -s "$ZIP/workflow-captain-pro-$1.zip" ] && echo 1 || echo 0) "$(git -C "$SRC/captain-pro" log --oneline -1) $(grep sha256 "$LOG/build-pro-$1.log" | head -1)"
}
for v in 0.1.0 0.1.1 0.1.2; do build_pro $v; done

# ---- 3. Sites -----------------------------------------------------------------------------------------------------
site() { # dir, db, url, extra PHP for wp-config.php
	mysql -e "DROP DATABASE IF EXISTS $2; CREATE DATABASE $2; GRANT ALL ON $2.* TO 'wp'@'localhost'; GRANT ALL ON $2.* TO 'wp'@'127.0.0.1';"
	mkdir -p "$1"
	rsync -a --exclude .git --exclude wp-config.php --exclude 'wp-content/plugins/*' --exclude 'wp-content/mu-plugins' --exclude 'wp-content/uploads' --exclude 'wp-content/upgrade' --exclude 'wp-content/debug.log' "$WP_SRC/" "$1/"
	mkdir -p "$1/wp-content/mu-plugins" "$1/wp-content/plugins"
	"$PHP" "$WPCLI" --allow-root --path="$1" config create --dbname="$2" --dbuser=wp --dbpass=wp --dbhost=127.0.0.1 --skip-check --extra-php <<EOF >/dev/null
define( 'WP_HOME', '$3' );
define( 'WP_SITEURL', '$3' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$LOG/debug-$(basename "$1").log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'E2E_MAIL_FILE', '$LOG/mail-$(basename "$1").jsonl' );
$4
EOF
	"$PHP" "$WPCLI" --allow-root --path="$1" core install --url="$3" --title="HTTPS E2E $(basename "$1")" --admin_user=admin --admin_password=admin-e2e-pass --admin_email=admin@example.test --skip-email 2>&1 | q
}

# Shop: reached only through the TLS front, so every request is HTTPS for WordPress.
site "$SHOP" wp_https_shop "https://$HOST" "\$_SERVER['HTTPS'] = 'on';"
cp "$CORE/bin/e2e/mu-plugins/e2e-test-site.php" "$SHOP/wp-content/mu-plugins/" # mails into a file
rsync -a "$WP_SRC/wp-content/plugins/woocommerce/" "$SHOP/wp-content/plugins/woocommerce/"
for o in "woocommerce_currency EUR" "woocommerce_default_country DE:BE" "woocommerce_coming_soon no"; do wshop option update $o >/dev/null; done
wshop plugin activate woocommerce >/dev/null
out=$(wshop plugin install "$ZIP/wp-license.zip" --activate | tr '\n' ' ')
rec c5 'shop: WP License Captain installed from its ZIP and active' $(wshop plugin is-active wp-license >/dev/null 2>&1; [[ "$out" == *activated* ]] && echo 1 || echo 0) "${out:0:300}"
wshop rewrite structure '/%postname%/' >/dev/null
"$PHP" -S "127.0.0.1:$SHOP_PORT" -t "$SHOP" "$CORE/bin/e2e/router.php" > "$LOG/php-shop.log" 2>&1 &
PIDS+=($!)
sed -i "/$HOSTS_MARK\$/d" /etc/hosts && echo "127.0.0.1 $HOST $HOSTS_MARK" >> /etc/hosts
tls valid
code=$(curl -s -o /dev/null -w '%{http_code}' --noproxy "$HOST" --cacert "$C/ca.crt" "https://$HOST/wp-json/")
sys=$(curl -s -o /dev/null -w '%{http_code}' --noproxy "$HOST" "https://$HOST/wp-json/" 2>&1; echo " exit $?")
rec c6 'TLS front: https://shop.test answers with the test CA, and is refused with the system CA store (the CA is not trusted globally)' $([ "$code" = 200 ] && [[ "$sys" == 000* ]] && echo 1 || echo 0) "with test CA: HTTP $code; system store: $sys"

wshop eval-file "$HERE/https/checks.php" shop_setup
KEY=$(wshop wplc signing-key --field=public_key | tail -1)
rec c7 'shop: Ed25519 signing key of the license server' $([ -n "$KEY" ] && echo 1 || echo 0) "$KEY"

# Client: Workflow Captain and Pro only from the ZIPs; the shop's address and pinned key in wp-config.php.
site "$CLIENT" wp_https_client "http://127.0.0.1:$CLIENT_PORT" "define( 'WORKFLOW_CAPTAIN_PRO_LICENSE_SERVER', 'https://$HOST' );
define( 'WORKFLOW_CAPTAIN_PRO_LICENSE_PUBLIC_KEYS', '$KEY' );
define( 'WORKFLOW_CAPTAIN_PRO_ACCOUNT_URL', 'https://$HOST/my-account/' );
define( 'E2E_HTTPS_CA', '$C/ca.crt' );
define( 'E2E_HTTPS_LOG', '$LOG/client-http.jsonl' );
define( 'FS_METHOD', 'direct' );"
cp "$HERE/https/e2e-https-client.php" "$CLIENT/wp-content/mu-plugins/"
for p in workflow-captain workflow-captain-pro-0.1.0; do
	out=$(wcli plugin install "$ZIP/$p.zip" --activate | tr '\n' ' ')
	rec "c8/$p" "client: $p installed from its ZIP and activated" $([[ "$out" == *activated* && "$out" != *Fatal* ]] && echo 1 || echo 0) "${out:0:300}"
done
"$PHP" -S "127.0.0.1:$CLIENT_PORT" -t "$CLIENT" "$CORE/bin/e2e/router.php" > "$LOG/php-client.log" 2>&1 &
PIDS+=($!)

# ---- 4. License over HTTPS, release 0.1.1, update with wp-cli ----------------------------------------------------
wcli eval-file "$HERE/https/checks.php" client_activate
LIB=$(wcli eval-file "$HERE/https/checks.php" client_lib | sed -n 's/^lib //p' | tail -1)
if [ "$REFRESH" = auto ]; then
	REFRESH=0; [ -n "$LIB" ] && "$PHP" -r 'exit(version_compare($argv[1], "2.5.1", "<") ? 0 : 1);' "$LIB" && REFRESH=1
fi
echo "license client $LIB, refresh before each invalid certificate: $REFRESH"
rel() { # version
	out=$(wshop wplc release create --product=workflow-captain-pro --version="$1" --zip="$ZIP/workflow-captain-pro-$1.zip" --publish --porcelain --reason="HTTPS E2E" | tr '\n' ' ')
	rec "h7/$1" "shop: release $1 of Workflow Captain Pro uploaded and published (wp wplc release create --publish)" $([[ "$out" =~ ^[0-9]+ ]] && echo 1 || echo 0) "$out"
}
rel 0.1.1
wcli eval-file "$HERE/https/checks.php" client_offer 0.1.1
list=$(wcli plugin list --update=available --fields=name,version,update_version --format=csv | tr '\n' ' ')
rec h9 'client: wp plugin list shows the update 0.1.0 -> 0.1.1' $([[ "$list" == *"workflow-captain-pro,0.1.0,0.1.1"* ]] && echo 1 || echo 0) "$list"
wshop eval-file "$HERE/https/checks.php" shop_grants base
wcli eval-file "$HERE/https/checks.php" client_cache_save
before=$(wc -l < "$LOG/client-http.jsonl")
out=$(wcli plugin update workflow-captain-pro | tr '\n' ' ')
wcli eval-file "$HERE/https/checks.php" client_cache_cleared h15
v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
rec h10 'client: wp plugin update workflow-captain-pro downloads over HTTPS and installs 0.1.1' $([ "$v" = 0.1.1 ] && [[ "$out" == *Success* ]] && echo 1 || echo 0) "version $v; ${out:0:300}"
same=$(cd "$ROOT" && rm -rf x && mkdir x && unzip -q "$ZIP/workflow-captain-pro-0.1.1.zip" -d x && diff -rq x/workflow-captain-pro "$CLIENT/wp-content/plugins/workflow-captain-pro" | head -3; rm -rf x)
rec h11 'client: the installed files are exactly the published 0.1.1 ZIP' $([ -z "$same" ] && echo 1 || echo 0) "${same:-identical}"
wshop eval-file "$HERE/https/checks.php" shop_grants 'h12=1+:1+'
dl=$(tail -n +"$((before + 1))" "$LOG/client-http.jsonl" | "$PHP" -r 'while ( $l = fgets( STDIN ) ) { $r = json_decode( $l, true ); echo $r["method"], " ", $r["url"], " ", $r["result"], "; "; }')
rec h13 'client: the update ran the whole chain over HTTPS: update check with download=true, one-time link (302), package stream (200)' $([[ "$dl" == *"POST https://shop.test/wp-json/wplc/v1/updates/check HTTP 200"* && "$dl" == *"updates/download/… HTTP 302"* && "$dl" == *"packages/… HTTP 200"* ]] && echo 1 || echo 0) "$dl"
v=$(grep -c '"sslverify":true' "$LOG/client-http.jsonl"); n=$(grep -c '"sslverify":false' "$LOG/client-http.jsonl")
list=$(wcli plugin list --update=available --fields=name,version,update_version --format=csv | tr '\n' ' ')
rec h16 'client: after the update to 0.1.1 (the newest release) wp plugin list shows no update for Pro (no stale offer)' $([[ "$list" != *workflow-captain-pro* ]] && echo 1 || echo 0) "${list:-empty}"
rec h14 'client: every request to shop.test ran with sslverify=true and the test CA bundle (log of http_api_debug)' $([ "$v" -gt 0 ] && [ "$n" = 0 ] && echo 1 || echo 0) "$v requests with verification, $n without; $(cut -c1-200 "$LOG/client-http.jsonl" | tail -3 | tr '\n' ' ')"

# ---- 5. Invalid certificates must fail closed --------------------------------------------------------------------
rel 0.1.2
wcli eval-file "$HERE/https/checks.php" client_offer 0.1.2
wshop eval-file "$HERE/https/checks.php" shop_grants base
# The offer of 0.1.2 is fetched once, above, with the valid certificate. Since license client 2.5.1 a failed update
# keeps it, so each certificate case starts from the offer the previous failure left (no new fetch in between).
for cert in untrusted wronghost expired; do
	if [ "$REFRESH" = 1 ]; then # license client before 2.5.1 only, see E2E_REFRESH_BEFORE_FAIL
		tls valid
		wcli eval-file "$HERE/https/checks.php" client_refresh
	fi
	tls "$cert"
	wcli eval-file "$HERE/https/checks.php" client_cert_fail "$cert"
	wcli eval-file "$HERE/https/checks.php" client_cache_save
	out=$(wcli plugin update workflow-captain-pro | tr '\n' ' ')
	v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
	rec "h22/$cert" "client: certificate \"$cert\": wp plugin update tries the download hook, which fails closed; Pro stays 0.1.1" $([ "$v" = 0.1.1 ] && [[ "$out" == *"wplc_connection_failed"* && "$out" != *"Updated 1 of 1"* ]] && echo 1 || echo 0) "version $v; ${out:0:300}"
	# The shop still presents the invalid certificate: the offer can only come from the kept cache.
	wcli eval-file "$HERE/https/checks.php" client_offer_kept "$cert"
	before=$(reqs)
	list=$(wcli plugin list --update=available --fields=name,version,update_version --format=csv | tr '\n' ' ')
	n=$(( $(reqs) - before ))
	rec "h25/$cert" "client: after the failed update (\"$cert\") wp plugin list still shows the update 0.1.1 -> 0.1.2, with no request to the shop" $([[ "$list" == *"workflow-captain-pro,0.1.1,0.1.2"* ]] && [ "$n" = 0 ] && echo 1 || echo 0) "$list; requests to the shop: $n"
done
tls valid
wshop eval-file "$HERE/https/checks.php" shop_grants 'h23=*:0'

# ---- 6. Expired license: no download -----------------------------------------------------------------------------
wshop eval-file "$HERE/https/checks.php" shop_grants base
wshop eval-file "$HERE/https/checks.php" shop_expire
wcli eval-file "$HERE/https/checks.php" client_expired
item=$(wcli eval 'require_once ABSPATH . "wp-admin/includes/plugin.php"; WorkflowCaptainPro\addon()->license()->updater()->flush(); delete_site_transient( "update_plugins" ); wp_update_plugins(); $t = get_site_transient( "update_plugins" ); echo wp_json_encode( $t->response["workflow-captain-pro/workflow-captain-pro.php"] ?? null );' | tail -1)
rec h35 'client: WordPress still names 0.1.2 but without a package (renewal hint instead of a download)' $([[ "$item" == *'"new_version":"0.1.2"'* && "$item" == *'"package":""'* ]] && echo 1 || echo 0) "$item"
out=$(wcli plugin update workflow-captain-pro | tr '\n' ' ')
v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
rec h36 'client: wp plugin update with the expired license installs nothing, Pro stays 0.1.1' $([ "$v" = 0.1.1 ] && echo 1 || echo 0) "version $v; ${out:0:300}"
wshop eval-file "$HERE/https/checks.php" shop_grants 'h33=0:0'

# ---- 7. Renewal, then the update through the admin (Plugins screen, admin-ajax.php "update-plugin") ---------------
wshop eval-file "$HERE/https/checks.php" shop_renew
wcli eval-file "$HERE/https/checks.php" client_renewed
wcli eval-file "$HERE/https/checks.php" client_refresh

# Checksum: (a) the file is changed on the client after the TLS transfer (option e2e_https_tamper of the mu-plugin):
# the license client compares the SHA-256 of the signed answer and deletes the file; (b) the package file in the shop
# is changed: the shop refuses to stream it (its own SHA-256 check) and nothing is installed either.
wcli option update e2e_https_tamper 1 >/dev/null
wcli eval-file "$HERE/https/checks.php" client_cache_save
out=$(wcli plugin update workflow-captain-pro | tr '\n' ' ')
v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
rec h44 'client: a package changed after the transfer is refused by the SHA-256 check of the license client, Pro stays 0.1.1' $([ "$v" = 0.1.1 ] && [[ "$out" == *"does not match the checksum"* ]] && echo 1 || echo 0) "version $v; ${out:0:300}"
wcli option delete e2e_https_tamper >/dev/null
wcli eval-file "$HERE/https/checks.php" client_offer_kept checksum-client
wcli eval-file "$HERE/https/checks.php" client_cache_save
pkg=$(ls "$SHOP/wp-content/uploads/wplc-packages/"workflow-captain-pro-0.1.2-*.zip | head -1)
cp "$pkg" "$ROOT/pkg.bak" && printf 'x' >> "$pkg"
out=$(wcli plugin update workflow-captain-pro | tr '\n' ' ')
v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
rec h45 'shop: a changed package file in the shop is not delivered, the client installs nothing (Pro stays 0.1.1)' $([ "$v" = 0.1.1 ] && [[ "$out" != *"Updated 1 of 1"* ]] && echo 1 || echo 0) "version $v; ${out:0:300}"
cp "$ROOT/pkg.bak" "$pkg" && rm -f "$ROOT/pkg.bak"
wcli eval-file "$HERE/https/checks.php" client_offer_kept checksum-shop

wshop eval-file "$HERE/https/checks.php" shop_grants base
wcli eval-file "$HERE/https/checks.php" client_cache_save
J="$ROOT/cookies.txt"; B="http://127.0.0.1:$CLIENT_PORT"
curl -s -c "$J" -b "$J" -o /dev/null "$B/wp-login.php"
curl -s -c "$J" -b "$J" -o /dev/null --data-urlencode log=admin --data-urlencode pwd=admin-e2e-pass --data-urlencode wp-submit=1 --data-urlencode testcookie=1 "$B/wp-login.php"
nonce=$(curl -s -b "$J" "$B/wp-admin/plugins.php" | grep -oE '"ajax_nonce":"[a-f0-9]+"' | head -1 | cut -d'"' -f4)
ajax=$(curl -s -b "$J" --data-urlencode action=update-plugin --data-urlencode _ajax_nonce="$nonce" --data-urlencode plugin=workflow-captain-pro/workflow-captain-pro.php --data-urlencode slug=workflow-captain-pro "$B/wp-admin/admin-ajax.php")
wcli eval-file "$HERE/https/checks.php" client_cache_cleared h46
v=$(wcli eval-file "$HERE/https/checks.php" client_version | tail -1)
rec h43 'client: update through the admin (Plugins screen, admin-ajax.php update-plugin) installs 0.1.2 over HTTPS' $([ "$v" = 0.1.2 ] && [[ "$ajax" == *'"success":true'* ]] && echo 1 || echo 0) "version $v; nonce ${nonce:+found}; ${ajax:0:300}"
wshop eval-file "$HERE/https/checks.php" shop_grants 'h42=1+:1+'
list=$(wcli plugin list --update=available --fields=name,version,update_version --format=csv | tr '\n' ' ')
rec h47 'client: after the update to 0.1.2 (the newest release) wp plugin list shows no update for Pro (no stale offer)' $([[ "$list" != *workflow-captain-pro* ]] && echo 1 || echo 0) "${list:-empty}"

# ---- 8. Logs ------------------------------------------------------------------------------------------------------
hits=$(cat "$LOG"/debug-*.log 2>/dev/null | grep -E 'PHP (Fatal|Warning|Parse|Deprecated)' | grep -E 'plugins/(workflow-captain|wp-license)' | sort | uniq -c | head -10)
rec h50 'no fatal/warning/deprecation of Workflow Captain, Pro or WP License Captain in the PHP logs' $([ -z "$hits" ] && echo 1 || echo 0) "${hits:-clean}"
pass=$(grep -c '"result":"PASS"' "$E2E_RESULTS"); fail=$(grep -c '"result":"FAIL"' "$E2E_RESULTS")
echo "HTTPS update E2E: $pass passed, $fail failed (results: $E2E_RESULTS)"
[ "$fail" = 0 ]

#!/bin/bash
# n8n connection checks against ANY n8n base URL, made for n8n Cloud (WF-N8N-12, docs/n8n/README.md, "n8n Cloud
# prüfen"). Not shipped (/bin is export-ignore). Unlike bin/e2e/n8n.sh it installs nothing and builds no test site:
# it sends the requests Workflow Captain Pro sends (outbound) and receives (inbound) and checks the answers.
#
#   N8N_URL=https://<name>.app.n8n.cloud N8N_HEADER_VALUE=... bin/e2e/n8n-remote-check.sh
#
# Secrets only from the environment, never as arguments and never stored; the results file shows *** instead. Read
# them without echo, e.g. `read -rs N8N_HEADER_VALUE; export N8N_HEADER_VALUE`.
#
# n8n (outbound, Workflow Captain -> n8n):
#   N8N_URL            base URL of n8n (required), e.g. https://acme.app.n8n.cloud
#   N8N_WEBHOOK_PATH   path of the webhook node, default workflow-captain-woocommerce-order-paid (docs/n8n/woocommerce-bezahlt.json)
#   N8N_HEADER_NAME    Header-Auth name, default X-WFC-Token
#   N8N_HEADER_VALUE   secret: value of the Header-Auth credential in n8n (outbound checks are skipped without it)
#   N8N_HMAC_SECRET    secret, optional: signing secret of the connection (default: a random one; n8n does not check it)
#   N8N_API_KEY        secret, optional: n8n API key (Settings -> n8n API) for workflow state and deduplication
#   N8N_STATUS_HELPER  1 = bin/e2e/n8n/e2e-antworten.json is imported and active (status codes, 40 s time-out)
#   N8N_REGION         informational, e.g. "EU (Frankfurt)" from the n8n Cloud admin panel
#   LATENCY_SAMPLES    connection tests for the latency check, default 5
# Site (inbound, n8n -> Workflow Captain Pro); n8n Cloud reaches only a public HTTPS address (tunnel or staging site):
#   SITE_URL           e.g. https://staging.example.com or the https URL of a cloudflared/ngrok tunnel
#   WFC_INBOUND_KEY    key of the inbound connection in Workflow Captain Pro
#   WFC_INBOUND_SECRET secret: inbound secret of that connection
#   WFC_INBOUND_TRIGGER, WFC_INBOUND_DATA   trigger key (default crm_lead) and data JSON (default {"lead_id":7,"source":"n8n"})
#   N8N_INBOUND_HELPER 1 = bin/e2e/n8n/e2e-eingehend.json is imported and active: the call then comes from n8n itself
# WordPress (optional): WP_PATH=<WordPress with Workflow Captain active> sends through the real SafeHttp of the core
#   from that server; WP_CLI (default: wp) is the WP-CLI command.
# Local run: N8N_LOCAL=1 allows http:// and private addresses (self-hosted n8n on 127.0.0.1); never for Cloud.
#
# Results: $RESULTS (default ${TMPDIR:-/tmp}/n8n-remote-results.jsonl), one JSON line per check. Exit code 1 when a
# check failed; SKIP marks checks whose variables are not set, INFO facts without an expectation.
set -uo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)
export RESULTS=${RESULTS:-${TMPDIR:-/tmp}/n8n-remote-results.jsonl}
[ -n "${N8N_URL:-}" ] || { sed -n '2,36p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }
if [ "${N8N_LOCAL:-}" = 1 ]; then
	export NO_PROXY="127.0.0.1,localhost${NO_PROXY:+,$NO_PROXY}" no_proxy="127.0.0.1,localhost${no_proxy:+,$no_proxy}"
fi

python3 -I "$HERE/n8n/remote_check.py"
rc=$?

if [ -n "${WP_PATH:-}" ]; then
	# shellcheck disable=SC2086 # WP_CLI may hold a command with arguments (e.g. "php wp-cli.phar --allow-root").
	${WP_CLI:-wp} --path="$WP_PATH" eval-file "$HERE/n8n-remote-safehttp.php" 2>&1 | grep -v -e '_load_textdomain_just_in_time' -e '^$'
	grep -q '"result": *"FAIL"' "$RESULTS" && rc=1
else
	echo "SKIP w1 - WordPress side (real SafeHttp from the sending server) needs WP_PATH"
fi

echo "Summary: $(grep -c '"PASS"' "$RESULTS") passed, $(grep -c '"FAIL"' "$RESULTS") failed, $(grep -c '"SKIP"' "$RESULTS") skipped ($RESULTS)"
exit $rc

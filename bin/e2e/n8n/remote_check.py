#!/usr/bin/env python3
"""Checks of the n8n connection against any n8n base URL, n8n Cloud included (WF-N8N-12). Not shipped (/bin is
export-ignore). Started by bin/e2e/n8n-remote-check.sh, which documents the variables; secrets come only from the
environment and are never written to the results (every secret value is replaced by *** in the details).

Same requests as Workflow Captain Pro sends and receives (docs/n8n/README.md, "Anfragen im Einzelnen"):
- outbound: POST of an envelope to the production URL of a webhook node with Header Auth, signed with
  X-Workflow-Captain-Timestamp/-Nonce/-Signature (HMAC-SHA256 over timestamp.nonce.body) and -Event-Id;
- inbound: POST to <site>/wp-json/workflow-captain-pro/v1/hooks/<key>, signed the same way with the inbound secret,
  directly from this machine and/or through the helper workflow bin/e2e/n8n/e2e-eingehend.json running in n8n.

Prints one line per check and appends one JSON line per check to $RESULTS. Exit code 1 when a check failed.
"""
import hashlib
import hmac
import ipaddress
import json
import os
import secrets
import socket
import ssl
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

E = os.environ.get
BASE = (E("N8N_URL") or "").rstrip("/")
LOCAL = E("N8N_LOCAL") == "1"
PATH = (E("N8N_WEBHOOK_PATH") or "workflow-captain-woocommerce-order-paid").strip("/")
HEADER = E("N8N_HEADER_NAME") or "X-WFC-Token"
HEADER_VALUE = E("N8N_HEADER_VALUE") or ""
HMAC_SECRET = E("N8N_HMAC_SECRET") or secrets.token_hex(32)
API_KEY = E("N8N_API_KEY") or ""
SITE = (E("SITE_URL") or "").rstrip("/")
IN_KEY = E("WFC_INBOUND_KEY") or ""
IN_SECRET = E("WFC_INBOUND_SECRET") or ""
IN_TRIGGER = E("WFC_INBOUND_TRIGGER") or "crm_lead"
IN_DATA = json.loads(E("WFC_INBOUND_DATA") or '{"lead_id": 7, "source": "n8n"}')
RESULTS = E("RESULTS") or os.path.join(os.environ.get("TMPDIR", "/tmp"), "n8n-remote-results.jsonl")
SAMPLES = max(1, int(E("LATENCY_SAMPLES") or "5"))
TIMEOUT = 10  # SafeHttp::TIMEOUT of the core (src/Security/SafeHttp.php)
SECRETS = [s for s in (HEADER_VALUE, E("N8N_HMAC_SECRET") or "", API_KEY, IN_SECRET) if len(s) >= 4]
FAILED = []

# Local targets never go through a proxy; public ones use the environment's proxy settings (HTTPS_PROXY).
if LOCAL:
    OPENER = urllib.request.build_opener(urllib.request.ProxyHandler({}))
else:
    OPENER = urllib.request.build_opener()


def redact(text):
    text = text if isinstance(text, str) else json.dumps(text, ensure_ascii=False, separators=(",", ":"))
    for s in SECRETS:
        text = text.replace(s, "***")
    return text[:700]


def rec(cid, name, result, detail=""):
    """result: PASS, FAIL, SKIP (not configured) or INFO (a fact to note, no expectation)."""
    row = {"id": cid, "name": name, "result": result, "detail": redact(detail)}
    with open(RESULTS, "a") as fh:
        fh.write(json.dumps(row, ensure_ascii=False) + "\n")
    print("%-4s %s - %s%s" % (result, cid, name, (" :: " + row["detail"]) if row["detail"] else ""))
    if result == "FAIL":
        FAILED.append(cid)


def check(cid, name, ok, detail=""):
    rec(cid, name, "PASS" if ok else "FAIL", detail)
    return ok


def http(method, url, headers=None, body=b"", timeout=30):
    """Returns (code, text, seconds, error). code 0 on a transport error (error holds its kind)."""
    req = urllib.request.Request(url, data=body if method != "GET" else None, method=method)
    for k, v in (headers or {}).items():
        req.add_header(k, v)
    t0 = time.monotonic()
    try:
        with OPENER.open(req, timeout=timeout) as res:
            return res.status, res.read(262144).decode("utf-8", "replace"), time.monotonic() - t0, ""
    except urllib.error.HTTPError as err:
        return err.code, err.read(262144).decode("utf-8", "replace"), time.monotonic() - t0, ""
    except (socket.timeout, TimeoutError):
        return 0, "", time.monotonic() - t0, "timeout"
    except urllib.error.URLError as err:
        reason = err.reason
        kind = "timeout" if isinstance(reason, (socket.timeout, TimeoutError)) else "%s: %s" % (type(reason).__name__, str(reason)[:160])
        return 0, "", time.monotonic() - t0, kind
    except OSError as err:
        return 0, "", time.monotonic() - t0, "%s: %s" % (type(err).__name__, str(err)[:160])


def sign(secret, ts, nonce, body):
    return hmac.new(secret.encode(), ("%s.%s." % (ts, nonce)).encode() + body, hashlib.sha256).hexdigest()


def envelope(etype="woocommerce.order.paid", event_id=None):
    """An envelope as Workflow Captain sends it (spec section 6), only the selected fields in data (no PII)."""
    return {
        "specversion": "1.0",
        "id": event_id or str(__import__("uuid").uuid4()),
        "type": etype,
        "source": "workflow-captain",
        "time": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "correlation_id": str(__import__("uuid").uuid4()),
        "subject": {"type": "order", "id": "1001"},
        "data": {"currency": "EUR", "total_minor": 4900, "payment_method": "bacs", "item_count": 2},
    }


def outbound(url, env, header_value=None, with_header=True, timeout=30):
    body = json.dumps(env, separators=(",", ":")).encode()
    ts, nonce = str(int(time.time())), secrets.token_hex(16)
    headers = {
        "Content-Type": "application/json",
        "User-Agent": "WorkflowCaptain-remote-check",
        "X-Workflow-Captain-Event-Id": env["id"],
        "X-Workflow-Captain-Timestamp": ts,
        "X-Workflow-Captain-Nonce": nonce,
        "X-Workflow-Captain-Signature": sign(HMAC_SECRET, ts, nonce, body),
    }
    if with_header:
        headers[HEADER] = HEADER_VALUE if header_value is None else header_value
    return http("POST", url, headers, body, timeout)


def host_ips(host):
    try:
        return sorted({ai[4][0] for ai in socket.getaddrinfo(host, None)})
    except OSError as err:
        return ["error:" + type(err).__name__]


def public(ip):
    try:
        addr = ipaddress.ip_address(ip)
    except ValueError:
        return False
    return addr.is_global and not addr.is_multicast


def target_checks(prefix, label, url):
    """URL form, DNS and TLS of a target, as the SafeHttp profile "webhook" sees it (public HTTPS only)."""
    parts = urllib.parse.urlsplit(url)
    host = parts.hostname or ""
    literal = True
    try:
        ipaddress.ip_address(host)
    except ValueError:
        literal = False
    https = parts.scheme == "https"
    if LOCAL:
        rec(prefix + "1", label + ": URL form (local run: HTTP and private addresses allowed, n8n profile with exception)", "INFO", "%s://%s" % (parts.scheme, parts.netloc))
    else:
        check(prefix + "1", label + ": HTTPS, host name (no IP literal), no user info in the URL", https and not literal and not parts.username and host != "", "%s://%s" % (parts.scheme, parts.netloc))
    ips = host_ips(host) if host else []
    via_proxy = bool(os.environ.get("HTTPS_PROXY") or os.environ.get("https_proxy")) and not LOCAL
    all_public = ips != [] and all(public(ip) for ip in ips)
    if LOCAL:
        rec(prefix + "2", label + ": addresses (local run; Cloud must resolve to public addresses only)", "INFO", ips)
    elif ips and ips[0].startswith("error:") and via_proxy:
        rec(prefix + "2", label + ": addresses not resolvable here (name resolution only through the proxy); WordPress resolves itself", "INFO", ips)
    else:
        check(prefix + "2", label + ": resolves to public addresses only (no private, loopback, link-local, CGNAT; SafeHttp needs no exception)", all_public, ips)
    if https:
        try:
            ctx = ssl.create_default_context(cafile=os.environ.get("SSL_CERT_FILE") or None)
            port = parts.port or 443
            if via_proxy:
                # Through the proxy only the curl/urllib path works; the certificate check then happens in http().
                code, _, secs, err = http("GET", "%s://%s/" % (parts.scheme, parts.netloc), timeout=15)
                check(prefix + "3", label + ": TLS handshake with a trusted certificate (through the proxy)", code > 0, "code:%s %s %.2fs" % (code, err, secs))
            else:
                with socket.create_connection((host, port), timeout=10) as raw, ctx.wrap_socket(raw, server_hostname=host) as tls:
                    cert = tls.getpeercert()
                    days = int((ssl.cert_time_to_seconds(cert["notAfter"]) - time.time()) / 86400)
                    check(prefix + "3", label + ": TLS 1.2+ with a trusted certificate, more than 14 days valid", tls.version() in ("TLSv1.2", "TLSv1.3") and days > 14, "%s, certificate valid for %d days" % (tls.version(), days))
        except (OSError, ssl.SSLError) as err:
            check(prefix + "3", label + ": TLS handshake with a trusted certificate", False, type(err).__name__ + ": " + str(err)[:200])
    elif not LOCAL:
        check(prefix + "3", label + ": TLS", False, "not HTTPS")


def n8n_api(path):
    code, text, _, err = http("GET", BASE + "/api/v1" + path, {"X-N8N-API-KEY": API_KEY, "Accept": "application/json"}, timeout=30)
    try:
        return code, json.loads(text) if text else {}
    except ValueError:
        return code, {"error": err or text[:200]}


def workflow_for_path(path):
    code, res = n8n_api("/workflows?limit=250")
    for wf in (res.get("data") or []) if isinstance(res, dict) else []:
        for node in wf.get("nodes", []):
            if node.get("type") == "n8n-nodes-base.webhook" and str(node.get("parameters", {}).get("path", "")).strip("/") == path:
                return code, wf
    return code, None


def executions_for(wf_id, event_id, want=1, tries=15):
    found = []
    for _ in range(tries):
        code, res = n8n_api("/executions?includeData=true&limit=50&workflowId=" + urllib.parse.quote(wf_id))
        found = []
        for ex in (res.get("data") or []) if isinstance(res, dict) else []:
            run = ex.get("data", {}).get("resultData", {}).get("runData", {})
            for node_runs in run.values():
                try:
                    body = node_runs[0]["data"]["main"][0][0]["json"]["body"]
                except (KeyError, IndexError, TypeError):
                    continue
                if isinstance(body, dict) and body.get("id") == event_id and ex.get("finished", ex.get("status") == "success"):
                    found.append(ex)
                break
        if len(found) >= want:
            break
        time.sleep(1)
    return sorted(found, key=lambda e: str(e.get("startedAt", "")))


def dedupe_out(ex):
    run = ex.get("data", {}).get("resultData", {}).get("runData", {})
    for name, runs in run.items():
        if name.startswith("Doppelte verwerfen"):
            try:
                return len(runs[0]["data"]["main"][0] or [])
            except (KeyError, IndexError, TypeError):
                return -1
    return -1


def inbound_direct(key, trigger, secret, data, nonce=None, ts_offset=0):
    body = json.dumps({"data": data}, separators=(",", ":")).encode()
    ts, nonce = str(int(time.time()) + ts_offset), nonce or secrets.token_hex(16)
    headers = {
        "Content-Type": "application/json",
        "X-Workflow-Captain-Trigger": trigger,
        "X-Workflow-Captain-Timestamp": ts,
        "X-Workflow-Captain-Nonce": nonce,
        "X-Workflow-Captain-Signature": sign(secret, ts, nonce, body),
    }
    code, text, secs, err = http("POST", "%s/wp-json/workflow-captain-pro/v1/hooks/%s" % (SITE, urllib.parse.quote(key)), headers, body)
    try:
        parsed = json.loads(text)
    except ValueError:
        parsed = text[:200]
    return {"status": code, "body": parsed, "seconds": round(secs, 2), "error": err, "nonce": nonce}


def inbound_via_n8n(payload):
    code, text, secs, err = http("POST", BASE + "/webhook/e2e-inbound", {"Content-Type": "application/json"}, json.dumps(payload).encode(), timeout=45)
    try:
        res = json.loads(text)
    except ValueError:
        res = {}
    res = res[0] if isinstance(res, list) and res else res
    return {"n8n": code, "status": int(res.get("status") or 0) if isinstance(res, dict) else 0, "body": res.get("body") if isinstance(res, dict) else None, "nonce": res.get("nonce", "") if isinstance(res, dict) else "", "seconds": round(secs, 2), "error": err}


def main():
    if not BASE:
        sys.exit("N8N_URL is not set (base URL of n8n, e.g. https://<name>.app.n8n.cloud)")
    open(RESULTS, "w").close()
    url = "%s/webhook/%s" % (BASE, PATH)
    mode = "local (HTTP/private allowed)" if LOCAL else "cloud/public (SafeHttp profile webhook rules)"
    rec("r0", "run against %s, mode %s, webhook path /webhook/%s, region %s" % (urllib.parse.urlsplit(BASE).netloc, mode, PATH, E("N8N_REGION") or "not given"), "INFO", "")

    # 1. Target: what WordPress checks before any request.
    target_checks("r", "n8n", BASE)
    code, text, secs, err = http("GET", BASE + "/healthz", timeout=15)
    rec("r4", "n8n /healthz (informational; n8n Cloud may not expose it)", "INFO", "code:%s %s %.2fs %s" % (code, err, secs, text[:80]))

    # 2. Outbound: the webhook node with Header Auth.
    if not HEADER_VALUE:
        rec("o1", "outbound checks need N8N_HEADER_VALUE (value of the Header-Auth credential in n8n)", "SKIP")
    else:
        code, text, secs, err = outbound(url, envelope(), with_header=False)
        check("o1", "without the auth header: n8n refuses (401/403); Workflow Captain books this as permanent (failed)", code in (401, 403), "code:%s %s" % (code, err))
        code, text, secs, err = outbound(url, envelope(), header_value="falsch-" + secrets.token_hex(8))
        check("o2", "with a wrong header value: n8n refuses (401/403)", code in (401, 403), "code:%s %s" % (code, err))
        env = envelope()
        code, text, secs, err = outbound(url, env)
        check("o3", "signed envelope with the right header value: 200 from the production URL within the 10 s limit of SafeHttp", code == 200 and secs < TIMEOUT, "code:%s %.2fs %s %s" % (code, secs, err, text[:120]))
        code2, _, secs2, err2 = outbound(url, env)
        check("o4", "same event id a second time (redelivery): accepted 200 (n8n drops it in \"Doppelte verwerfen\")", code2 == 200, "code:%s %.2fs %s" % (code2, secs2, err2))
        times = []
        codes = []
        for _ in range(SAMPLES):
            c, _, s, e = outbound(url, envelope("workflow.connection.test"))
            times.append(s)
            codes.append(c or e)
        times.sort()
        p50, worst = times[len(times) // 2], times[-1]
        check("o5", "latency over %d connection tests: all 200, slowest under the 10 s limit (warning above 5 s)" % SAMPLES, set(codes) == {200} and worst < TIMEOUT, "p50 %.2fs, max %.2fs, codes %s%s" % (p50, worst, codes, ", WARNING: above 5 s" if worst > 5 else ""))
        c, t, _, e = outbound("%s/webhook-test/%s" % (BASE, PATH), envelope("workflow.connection.test"))
        check("o6", "test URL /webhook-test/ while nobody listens in the editor: 404 (Workflow Captain refuses it for active connections)", c == 404, "code:%s %s" % (c, e))
        c, t, _, e = outbound("%s/webhook/workflow-captain-gibt-es-nicht-%s" % (BASE, secrets.token_hex(4)), envelope("workflow.connection.test"))
        check("o7", "unknown or inactive production path: 404 (permanent, outbox failed)", c == 404, "code:%s %s" % (c, e))

        if E("N8N_STATUS_HELPER") == "1":
            # bin/e2e/n8n/e2e-antworten.json in n8n: fixed status codes. In n8n Cloud the answer passes the provider's edge.
            hook = "0d8f1c55-0001-4b6e-9a51-1d0c3a7e0101"
            got = {}
            for want in (500, 429, 400):
                c, _, _, e = outbound("%s/webhook/%s/e2e-status/%d" % (BASE, hook, want), envelope("e2etest.status"), with_header=False)
                got[want] = c or e
            check("o8", "status codes of n8n arrive unchanged (500 and 429 temporary, 400 permanent)", got == {500: 500, 429: 429, 400: 400}, got)
            c, _, s, e = outbound(BASE + "/webhook/e2e-slow", envelope("e2etest.status.slow"), with_header=False, timeout=TIMEOUT)
            check("o9", "n8n answers after 40 s: the client gives up after 10 s (SafeHttp::TIMEOUT), Workflow Captain retries", c == 0 and e == "timeout" and TIMEOUT - 1 <= s <= TIMEOUT + 5, "code:%s %s %.1fs" % (c, e, s))
        else:
            rec("o8", "status codes and time-out through n8n (needs N8N_STATUS_HELPER=1 and bin/e2e/n8n/e2e-antworten.json active)", "SKIP")

        # 3. What n8n stored (public API, paid plans of n8n Cloud and every self-hosted n8n).
        if API_KEY:
            c, wf = workflow_for_path(PATH)
            if not wf:
                check("a1", "n8n API: workflow with the webhook path found and active", False, "API code:%s, path %s not found" % (c, PATH))
            else:
                check("a1", "n8n API: workflow with the webhook path found and active", bool(wf.get("active")), "id:%s active:%s" % (wf.get("id"), wf.get("active")))
                exs = executions_for(str(wf["id"]), env["id"], want=2)
                if not exs:
                    rec("a2", "n8n saved no execution of the test event (\"Save successful production executions\" off?): deduplication not checkable here", "INFO", "")
                else:
                    out = [dedupe_out(x) for x in exs[:2]]
                    check("a2", "\"Doppelte verwerfen\" passes the first delivery and drops the second (same event id)", len(out) == 2 and out[0] == 1 and out[1] == 0, {"executions": [x.get("id") for x in exs[:2]], "items_after_dedupe": out})
                    dump = json.dumps(exs[0])
                    rec("a3", "does n8n keep the Header-Auth value in the saved execution? (README: restrict access or do not save successful executions)", "INFO", "yes" if HEADER_VALUE and HEADER_VALUE in dump else "no")
        else:
            rec("a1", "n8n API checks need N8N_API_KEY (workflow active, deduplication in the executions)", "SKIP")

    # 4. Inbound: n8n calls the site. n8n Cloud reaches only a public HTTPS site.
    if not SITE:
        rec("i0", "inbound checks need SITE_URL (public HTTPS address of the site for n8n Cloud: tunnel or staging)", "SKIP")
    else:
        target_checks("i", "site", SITE)
        if IN_KEY and IN_SECRET:
            ok = inbound_direct(IN_KEY, IN_TRIGGER, IN_SECRET, IN_DATA)
            check("i4", "inbound, signed from here: 202 accepted (captured or duplicate)", ok["status"] == 202 and isinstance(ok["body"], dict) and ok["body"].get("result") in ("captured", "duplicate"), ok)
            rep = inbound_direct(IN_KEY, IN_TRIGGER, IN_SECRET, IN_DATA, nonce=ok["nonce"])
            check("i5", "same nonce again: 409 replay", rep["status"] == 409, rep)
            bad = inbound_direct(IN_KEY, IN_TRIGGER, "falsch-" + secrets.token_hex(16), IN_DATA)
            check("i6", "wrong secret: 401", bad["status"] == 401, bad)
            old = inbound_direct(IN_KEY, IN_TRIGGER, IN_SECRET, IN_DATA, ts_offset=-900)
            check("i7", "timestamp 15 minutes old: 401", old["status"] == 401, old)
            if E("N8N_INBOUND_HELPER") == "1":
                # The helper workflow signs in n8n (Crypto node) and calls the site from n8n's network.
                via = inbound_via_n8n({"key": IN_KEY, "trigger": IN_TRIGGER, "secret": IN_SECRET, "wp": SITE, "data": IN_DATA})
                check("i8", "inbound from n8n itself (helper e2e-inbound: Crypto HMAC + HTTP Request): 202", via["n8n"] == 200 and via["status"] == 202, via)
                again = inbound_via_n8n({"key": IN_KEY, "trigger": IN_TRIGGER, "secret": IN_SECRET, "wp": SITE, "nonce": via["nonce"], "data": IN_DATA})
                check("i9", "replay from n8n with the same nonce: 409", again["status"] == 409, again)
            else:
                rec("i8", "inbound from n8n itself needs N8N_INBOUND_HELPER=1 and bin/e2e/n8n/e2e-eingehend.json active in n8n", "SKIP")
        else:
            rec("i4", "inbound calls need WFC_INBOUND_KEY and WFC_INBOUND_SECRET (inbound connection in Workflow Captain Pro)", "SKIP")

    passed = sum(1 for line in open(RESULTS) if '"PASS"' in line)
    print("%d passed, %d failed (%s)" % (passed, len(FAILED), RESULTS))
    return 1 if FAILED else 0


if __name__ == "__main__":
    sys.exit(main())

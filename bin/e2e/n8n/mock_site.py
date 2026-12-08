#!/usr/bin/env python3
"""Stand-in for the inbound route of Workflow Captain Pro, to try bin/e2e/n8n-remote-check.sh without Pro. Not shipped.

    python3 -I bin/e2e/n8n/mock_site.py <port> <connection-key> <trigger>    # secret from $WFC_INBOUND_SECRET

POST /wp-json/workflow-captain-pro/v1/hooks/<key> answers like Pro does (docs/n8n/README.md): 202 captured (202
duplicate for the same timestamp and nonce is not modelled), 401 bad_signature / stale_timestamp / unknown_connection,
403 trigger_not_allowed, 409 replay. It is a model of the documented behavior, not Pro itself: a run against it shows
that the check script signs and reads answers correctly, not that Pro behaves this way.
"""
import hashlib
import hmac
import http.server
import json
import os
import sys
import time

PORT, KEY, TRIGGER = int(sys.argv[1]), sys.argv[2], sys.argv[3]
SECRET = os.environ.get("WFC_INBOUND_SECRET", "")
SEEN = set()


class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def answer(self, code, body):
        raw = json.dumps(body).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def do_POST(self):  # noqa: N802 (http.server API)
        body = self.rfile.read(int(self.headers.get("Content-Length") or 0))
        prefix = "/wp-json/workflow-captain-pro/v1/hooks/"
        if not self.path.startswith(prefix):
            return self.answer(404, {"code": "rest_no_route"})
        if self.path[len(prefix):] != KEY:
            return self.answer(401, {"code": "workflow_captain_pro_unknown_connection", "message": "unknown_connection"})
        ts = self.headers.get("X-Workflow-Captain-Timestamp", "")
        nonce = self.headers.get("X-Workflow-Captain-Nonce", "")
        sig = self.headers.get("X-Workflow-Captain-Signature", "")
        want = hmac.new(SECRET.encode(), ("%s.%s." % (ts, nonce)).encode() + body, hashlib.sha256).hexdigest()
        if not hmac.compare_digest(want, sig):
            return self.answer(401, {"code": "bad_signature"})
        if not ts.isdigit() or abs(time.time() - int(ts)) > 300:
            return self.answer(401, {"code": "stale_timestamp"})
        if nonce in SEEN:
            return self.answer(409, {"code": "replay"})
        if self.headers.get("X-Workflow-Captain-Trigger") != TRIGGER:
            return self.answer(403, {"code": "trigger_not_allowed"})
        SEEN.add(nonce)
        return self.answer(202, {"status": "accepted", "request_id": nonce, "result": "captured"})


http.server.ThreadingHTTPServer(("127.0.0.1", PORT), Handler).serve_forever()

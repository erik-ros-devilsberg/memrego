"""Shared test plumbing: a fake HTTP opener and a one-call CLI runner.

No test touches the network. The fake opener records every request the CLI
builds and answers with a canned status and body, or raises the error urllib
would raise.
"""

import io
import json
import os
import sys
import tempfile
import urllib.error

# Make the `hub` package importable without installing it.
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from hub.cli import main  # noqa: E402

TOKEN = "42|s3cr3t-token-value"
BASE = "https://hub.test"

# A complete config; tests delete or override keys as needed.
ENV = {
    "AGILE_AGENTIC_API_URL": BASE,
    "AGILE_AGENTIC_ACCESS_TOKEN": TOKEN,
    "AGILE_AGENTIC_PROJECT": "memrego",
}


class FakeResponse:
    def __init__(self, status, body, headers=None):
        self.status = status
        self._body = body
        self.headers = headers or {}

    def read(self):
        return self._body

    def __enter__(self):
        return self

    def __exit__(self, *exc):
        return False


class FakeOpener:
    """Stands in for urllib.request.urlopen.

    `responses` is a list consumed in order; each item is either
    (status, payload) or an exception instance to raise.
    """

    def __init__(self, *responses, headers=None):
        self.responses = list(responses) or [(200, {"data": []})]
        self.requests = []
        # Response headers on every success (the server's plugin version).
        self.headers = headers or {}

    def __call__(self, request, timeout=None):
        self.requests.append(request)
        item = self.responses.pop(0) if len(self.responses) > 1 else self.responses[0]
        if isinstance(item, Exception):
            raise item
        status, payload = item
        # `raw` stands in for a non-JSON body (an image).
        body = getattr(self, "raw", None) or (b"" if payload is None else json.dumps(payload).encode())
        return FakeResponse(status, body, self.headers)

    @property
    def last(self):
        return self.requests[-1]

    def last_json(self):
        data = self.last.data
        return None if data is None else json.loads(data.decode())


def http_error(status, payload, headers=None):
    """The exception urlopen raises for a non-2xx response."""
    body = io.BytesIO(json.dumps(payload).encode())
    return urllib.error.HTTPError(BASE + "/x", status, "error", headers or {}, body)


def run(argv, env=None, opener=None, cwd=None):
    """Run the CLI in-process; return (exit_code, stdout, stderr, opener)."""
    opener = opener or FakeOpener()
    out, err = io.StringIO(), io.StringIO()
    code = main(
        argv,
        environ=ENV if env is None else env,
        cwd=cwd or tempfile.mkdtemp(),
        opener=opener,
        stdout=out,
        stderr=err,
    )
    return code, out.getvalue(), err.getvalue(), opener

"""Config, HTTP and errors: everything the resource commands share.

Standard library only, so the CLI runs anywhere Python 3.9+ does.
"""

import json
import mimetypes
import os
import urllib.error
import urllib.parse
import urllib.request

URL_VAR = "AGILE_AGENTIC_API_URL"
TOKEN_VAR = "AGILE_AGENTIC_ACCESS_TOKEN"
PROJECT_VAR = "AGILE_AGENTIC_PROJECT"

# Hosts the CLI may reach over plain http: this machine only.
LOCAL_HOSTS = ("localhost", "127.0.0.1", "::1")

# Exit codes. An agent branches on these, so they are part of the contract.
EXIT_GENERIC = 1
EXIT_AUTH = 2        # 401: token missing, wrong or revoked
EXIT_FORBIDDEN = 3   # 403: out of the token's scope, or the owner's role forbids it
EXIT_NOT_FOUND = 4   # 404
EXIT_VALIDATION = 5  # 422: the API names the fields
EXIT_CONFIG = 6      # a required setting is missing
EXIT_NETWORK = 7     # the API could not be reached

STATUS_EXIT = {401: EXIT_AUTH, 403: EXIT_FORBIDDEN, 404: EXIT_NOT_FOUND, 422: EXIT_VALIDATION}

# The server names the plugin version it ships on every response.
VERSION_HEADER = "X-Hub-Plugin-Version"
UPDATE_COMMAND = "claude plugin marketplace update memrego && claude plugin update hub@memrego"
MANIFEST = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), ".claude-plugin", "plugin.json")


def plugin_version():
    """This plugin's version, from its manifest; None when unreadable."""
    try:
        with open(MANIFEST) as fh:
            return json.load(fh).get("version")
    except (OSError, ValueError, AttributeError):
        return None


def parse_version(text):
    try:
        return tuple(int(part) for part in str(text).split("."))
    except ValueError:
        return None


def is_older(mine, theirs):
    """Whether version `mine` is older than `theirs`; False when either is unreadable."""
    a, b = parse_version(mine), parse_version(theirs)
    return a is not None and b is not None and a < b


def version_warning(server_version):
    """The warning for an out-of-date plugin, or None."""
    mine = plugin_version()
    if not server_version or not is_older(mine, server_version):
        return None
    return (f"Warning: hub plugin {mine} is older than the server's {server_version}; "
            f"commands may fail. Update it: {UPDATE_COMMAND} (then restart Claude Code).")


class HubError(Exception):
    """A failure with a message for stderr and an exit code for the agent."""

    def __init__(self, message, exit_code=EXIT_GENERIC):
        super().__init__(message)
        self.exit_code = exit_code


def read_env_file(path):
    """Parse a .env file into a dict. Handles `KEY=value`, an optional
    `export ` prefix, quoted values and comments; nothing more exotic."""
    values = {}
    try:
        with open(path) as fh:
            lines = fh.read().splitlines()
    except OSError:
        return values

    for line in lines:
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        if line.startswith("export "):
            line = line[len("export "):]
        key, value = line.split("=", 1)
        value = value.strip()
        if value[:1] in ("'", '"') and value[0] in value[1:]:
            # Quoted: keep what is between the quotes, drop anything after.
            value = value[1:value.index(value[0], 1)]
        elif " #" in value:
            value = value[:value.index(" #")].rstrip()
        values[key.strip()] = value
    return values


def credentials_path(environ):
    """The user's token file, or None without a home directory."""
    home = environ.get("HOME") or environ.get("USERPROFILE")
    config = environ.get("XDG_CONFIG_HOME") or (home and os.path.join(home, ".config"))
    return os.path.join(config, "memrego", "credentials") if config else None


def user_token(path, url):
    """The user's token for the hub at `url`: the file has one line per hub, its
    URL and the token; the last line for a hub wins, so a new token is simply
    added. Only the same URL matches, so a token never goes to another hub."""
    try:
        with open(path) as fh:
            lines = [line.split() for line in fh]
    except (OSError, TypeError, ValueError):
        return None
    for parts in reversed(lines):
        if len(parts) == 2 and parts[0].rstrip("/") == url.rstrip("/"):
            return parts[1]
    return None


class Config:
    """Settings from the environment first, then the working directory's .env.
    The token may also come from the user's token file, by hub URL."""

    def __init__(self, environ, cwd, project_override=None):
        file_values = read_env_file(os.path.join(cwd, ".env"))
        # Relative file arguments (an image to upload) resolve against it too.
        self.cwd = cwd

        def get(name):
            return environ.get(name) or file_values.get(name) or None

        self.url = get(URL_VAR)
        self.credentials = credentials_path(environ)
        self.token = get(TOKEN_VAR) or (user_token(self.credentials, self.url) if self.url else None)
        self._project = project_override or get(PROJECT_VAR)

    def require(self):
        """Fail before any request when the connection settings are missing.
        The message names the variable, never a value."""
        if not self.url:
            raise HubError(f"Missing {URL_VAR}. Set it in the environment or in .env.", EXIT_CONFIG)
        if not self.token:
            place = f"a line for {self.url} in {self.credentials}, or " if self.credentials else ""
            raise HubError(f"No token: add {place}{TOKEN_VAR} in the environment or in .env.", EXIT_CONFIG)
        # The token goes in a header on every request: never over plain HTTP,
        # except to this machine.
        parts = urllib.parse.urlsplit(self.url)
        if parts.scheme != "https" and not (parts.scheme == "http" and parts.hostname in LOCAL_HOSTS):
            raise HubError(f"{URL_VAR} must use https (plain http only for localhost).", EXIT_CONFIG)

    @property
    def project(self):
        if not self._project:
            raise HubError(f"Missing {PROJECT_VAR}. Set it in the environment or .env, or pass --project.",
                           EXIT_CONFIG)
        return self._project


def segment(value):
    """Escape one path segment, so a slug can never change the route."""
    return urllib.parse.quote(str(value), safe="")


class Client:
    """Talks to /api/agent/v1. `opener` is urllib's urlopen, swapped out in tests."""

    def __init__(self, config, opener=None):
        config.require()
        self.config = config
        self.base = config.url.rstrip("/") + "/api/agent/v1"
        self.opener = opener or urllib.request.urlopen
        self.server_version = None  # from the last reply, success or error

    def project_path(self, *parts):
        """`/projects/<project>/<parts...>`, every part escaped."""
        return "/" + "/".join(segment(p) for p in ("projects", self.config.project) + parts)

    def request(self, method, path, body=None, query=None, file=None):
        """Send one request; return the decoded JSON, or None for an empty reply.
        `file` is `(field, path)`: the file goes up as multipart form data."""
        raw = self.send(method, path, body=body, query=query, file=file)
        return json.loads(raw.decode()) if raw else None

    def download(self, path, dest):
        """GET a file (an image) and save it at `dest`, relative to the working
        directory; return what was saved."""
        raw = self.send("GET", path)
        target = os.path.join(self.config.cwd, dest)
        try:
            with open(target, "wb") as fh:
                fh.write(raw)
        except OSError as error:
            raise HubError(f"Could not write {target}: {error.strerror}") from None
        return {"saved": dest, "bytes": len(raw)}

    def send(self, method, path, body=None, query=None, file=None):
        """Send one request; return the raw reply body."""
        url = self.base + path
        if query:
            url += "?" + urllib.parse.urlencode(query)

        headers = {"Authorization": "Bearer " + self.config.token, "Accept": "application/json"}
        data = None
        if body is not None:
            data = json.dumps(body).encode()
            headers["Content-Type"] = "application/json"
        if file is not None:
            data, headers["Content-Type"] = self.multipart(*file)

        request = urllib.request.Request(url, data=data, headers=headers, method=method)
        try:
            with self.opener(request, timeout=30) as response:
                self.note_version(response.headers)
                raw = response.read()
        except urllib.error.HTTPError as error:
            self.note_version(error.headers)
            raise http_failure(error) from None
        except urllib.error.URLError as error:
            raise HubError(f"Could not reach {self.config.url}: {error.reason}", EXIT_NETWORK) from None

        return raw

    def note_version(self, headers):
        version = headers.get(VERSION_HEADER) if headers is not None else None
        if version:
            self.server_version = version

    def multipart(self, field, path):
        """One file as a multipart/form-data body; returns (body, content type)."""
        path = os.path.join(self.config.cwd, path)
        try:
            with open(path, "rb") as fh:
                content = fh.read()
        except OSError as error:
            raise HubError(f"Could not read {path}: {error.strerror}") from None

        boundary = "hub-" + os.urandom(12).hex()
        name = os.path.basename(path).replace('"', "")
        kind = mimetypes.guess_type(name)[0] or "application/octet-stream"
        head = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"{field}\"; filename=\"{name}\"\r\n"
                f"Content-Type: {kind}\r\n\r\n").encode()
        return head + content + f"\r\n--{boundary}--\r\n".encode(), "multipart/form-data; boundary=" + boundary


def http_failure(error):
    """Turn an HTTP error into a HubError: status, the API's message, and for
    422 every field error on its own line."""
    try:
        payload = json.loads(error.read().decode())
    except (ValueError, UnicodeDecodeError):
        payload = {}
    if not isinstance(payload, dict):
        payload = {}

    lines = [f"HTTP {error.code}: {payload.get('message') or error.reason}"]
    for field, messages in (payload.get("errors") or {}).items():
        for message in messages if isinstance(messages, list) else [messages]:
            lines.append(f"  {field}: {message}")

    return HubError("\n".join(lines), STATUS_EXIT.get(error.code, EXIT_GENERIC))

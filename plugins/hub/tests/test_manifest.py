"""routes.json is the contract between the CLI and the API.

Each manifest entry names an API route and an example command line. Running
every example must hit exactly that route, and every CLI command must appear in
at least one example. The PHP side (AgentCliRouteManifestTest) checks the same
file against Laravel's route table, so a route added on either side without the
other fails a test.
"""

import json
import os
import re
import tempfile
import unittest
from urllib.parse import urlsplit

from helpers import FakeOpener, run

from hub.cli import build_parser

MANIFEST = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "routes.json")


def load_manifest():
    with open(MANIFEST) as fh:
        return json.load(fh)


def uri_pattern(uri):
    """`api/agent/v1/projects/{project:slug}/stories` -> a regex for a concrete path."""
    parts = re.split(r"\{[^}]+\}", uri)
    return re.compile("^/" + "[^/]+".join(re.escape(p) for p in parts) + "$")


def cli_commands():
    """Every `<resource> <action>` pair the parser accepts."""
    commands = set()
    parser = build_parser()
    for resource_action in parser._subparsers._group_actions:
        for resource, sub in resource_action.choices.items():
            if sub._subparsers is None:
                commands.add(resource)
                continue
            for action_group in sub._subparsers._group_actions:
                for action in action_group.choices:
                    commands.add(resource + " " + action)
    return commands


class ManifestTest(unittest.TestCase):
    def test_every_example_hits_its_route(self):
        # The image upload example reads `shot.png` from the working directory.
        cwd = tempfile.mkdtemp()
        with open(os.path.join(cwd, "shot.png"), "wb") as fh:
            fh.write(b"\x89PNG")
        for entry in load_manifest():
            with self.subTest(example=entry["example"]):
                # Two responses: `tasks assign --me` looks up whoami first.
                opener = FakeOpener((200, {"id": 1}), (200, {"data": {}}))
                code, _, err, opener = run(entry["example"], opener=opener, cwd=cwd)
                self.assertEqual(code, 0, err)
                request = opener.last
                self.assertEqual(request.get_method(), entry["method"])
                self.assertRegex(urlsplit(request.full_url).path, uri_pattern(entry["uri"]))

    def test_every_cli_command_is_in_the_manifest(self):
        covered = {" ".join(a for a in e["example"][:2] if not a.startswith("-")) for e in load_manifest()}
        # `whoami` has no action; the join above yields just the resource.
        covered = {c.split(" ")[0] if c.startswith("whoami") else c for c in covered}
        self.assertEqual(cli_commands() - covered, set())

    def test_entries_are_unique(self):
        keys = [(e["method"], e["uri"]) for e in load_manifest()]
        self.assertEqual(len(keys), len(set(keys)))


if __name__ == "__main__":
    unittest.main()

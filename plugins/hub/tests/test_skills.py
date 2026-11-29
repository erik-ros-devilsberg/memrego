"""The plugin packaging and the skills stay in step with the CLI.

Every `hub` command line written in a skill is run through the real parser
(with the fake opener), so a skill can never teach an agent a command or
option the CLI doesn't have.
"""

import json
import os
import re
import shlex
import tempfile
import unittest

from helpers import FakeOpener, run

PLUGIN = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
REPO = os.path.dirname(os.path.dirname(PLUGIN))
SKILLS = os.path.join(PLUGIN, "skills")
EXPECTED_SKILLS = {"setup", "requests", "backlog", "work", "commit"}

# The one way a skill calls the CLI; everything after it is the argv.
INVOCATION = re.compile(r'python3 "\$\{CLAUDE_PLUGIN_ROOT\}/bin/hub" ([^\n`]*)')


def skill_text(name):
    with open(os.path.join(SKILLS, name, "SKILL.md")) as fh:
        return fh.read()


def frontmatter(text):
    match = re.match(r"^---\n(.*?)\n---\n", text, re.S)
    return dict(re.findall(r"^(\w[\w-]*): *(.*)$", match.group(1), re.M)) if match else {}


class PackagingTest(unittest.TestCase):
    def test_plugin_manifest(self):
        with open(os.path.join(PLUGIN, ".claude-plugin", "plugin.json")) as fh:
            manifest = json.load(fh)
        self.assertEqual(manifest["name"], "hub")
        self.assertTrue(manifest.get("description"))
        self.assertTrue(manifest.get("version"))

    def test_marketplace_lists_the_plugin_at_its_path(self):
        with open(os.path.join(REPO, ".claude-plugin", "marketplace.json")) as fh:
            marketplace = json.load(fh)
        entry = next(p for p in marketplace["plugins"] if p["name"] == "hub")
        source = os.path.normpath(os.path.join(REPO, entry["source"]))
        self.assertEqual(source, PLUGIN)

    def test_the_marketplace_is_named_memrego(self):
        # The plugin installs as hub@memrego.
        with open(os.path.join(REPO, ".claude-plugin", "marketplace.json")) as fh:
            self.assertEqual(json.load(fh)["name"], "memrego")

    def test_no_file_carries_the_old_product_name(self):
        roots = [PLUGIN, os.path.join(REPO, ".claude-plugin")]
        old = re.compile(r"central[ _-]?planning", re.I)
        for root in roots:
            for dirpath, dirnames, filenames in os.walk(root):
                dirnames[:] = [d for d in dirnames if d != "__pycache__"]
                for name in filenames:
                    path = os.path.join(dirpath, name)
                    with open(path, encoding="utf-8") as fh:
                        self.assertIsNone(old.search(fh.read()), path)


class SkillTest(unittest.TestCase):
    def setUp(self):
        # The image upload example reads `shot.png` from the working directory.
        self.cwd = tempfile.mkdtemp()
        with open(os.path.join(self.cwd, "shot.png"), "wb") as fh:
            fh.write(b"\x89PNG")
    def test_the_expected_skills_exist(self):
        found = {d for d in os.listdir(SKILLS) if os.path.isfile(os.path.join(SKILLS, d, "SKILL.md"))}
        self.assertEqual(found, EXPECTED_SKILLS)

    def test_each_skill_has_a_name_and_description(self):
        for name in EXPECTED_SKILLS:
            with self.subTest(skill=name):
                meta = frontmatter(skill_text(name))
                self.assertEqual(meta.get("name"), name)
                self.assertGreater(len(meta.get("description", "")), 40)

    def test_each_skill_explains_the_exit_codes(self):
        for name in EXPECTED_SKILLS:
            with self.subTest(skill=name):
                text = skill_text(name)
                for code in range(1, 8):
                    self.assertRegex(text, rf"\|\s*{code}\s*\|")

    def test_skills_never_hardcode_the_cli_path(self):
        for name in EXPECTED_SKILLS:
            with self.subTest(skill=name):
                text = skill_text(name)
                self.assertNotIn("plugins/hub/bin", text)
                self.assertNotRegex(text, r"(?<!\$\{CLAUDE_PLUGIN_ROOT\}/)bin/hub")

    def test_every_command_in_a_skill_is_a_valid_cli_call(self):
        for name in EXPECTED_SKILLS:
            calls = INVOCATION.findall(skill_text(name))
            self.assertTrue(calls, f"{name} shows no hub command")
            for call in calls:
                # A call continued on the next line (heredoc example) is
                # checked up to the continuation.
                call = call.rstrip().rstrip("\\").rstrip()
                with self.subTest(skill=name, call=call):
                    opener = FakeOpener((200, {"id": 1}), (200, {"data": {}}))
                    code, _, err, _ = run(shlex.split(call), opener=opener, cwd=self.cwd)
                    self.assertEqual(code, 0, err)

    def test_the_commit_skill_runs_the_plugin_commit_script(self):
        text = skill_text("commit")
        self.assertIn('python3 "${CLAUDE_PLUGIN_ROOT}/bin/commit"', text)
        self.assertTrue(os.access(os.path.join(PLUGIN, "bin", "commit"), os.X_OK))
        for code in range(1, 4):
            self.assertRegex(text, rf"\*\*Exit {code}\*\*")

    def test_the_commit_skill_defaults_to_the_running_sprint_and_never_pushes(self):
        text = skill_text("commit")
        self.assertIn("sprints list", text)
        self.assertIn("Never pushes", text)
        self.assertNotRegex(text, r"git push")

    def test_a_skill_that_sets_review_respects_human_sends_to_review(self):
        # An agent whose token has the setting on must report and stop instead
        # of setting `review` (the API refuses it with a 422).
        for name in EXPECTED_SKILLS:
            text = skill_text(name)
            if "`review`" not in text:
                continue
            with self.subTest(skill=name):
                self.assertIn("human_sends_to_review", text)
                self.assertIn("whoami", text)


if __name__ == "__main__":
    unittest.main()

"""The commit script: bump version.json, stage everything, commit with a UTC timestamp, never push.

Each test runs `bin/commit` as a command against a throwaway git repository.
"""

import json
import os
import re
import subprocess
import sys
import tempfile
import unittest

PLUGIN = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SCRIPT = os.path.join(PLUGIN, "bin", "commit")

GIT_ENV = {
    "GIT_AUTHOR_NAME": "Test",
    "GIT_AUTHOR_EMAIL": "test@example.test",
    "GIT_COMMITTER_NAME": "Test",
    "GIT_COMMITTER_EMAIL": "test@example.test",
    "GIT_CONFIG_GLOBAL": os.devnull,
    "GIT_CONFIG_NOSYSTEM": "1",
}

SUBJECT = re.compile(r"^\[(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})\] - (.*)$")


class CommitScriptTest(unittest.TestCase):
    def setUp(self):
        self.repo = tempfile.mkdtemp()
        self.git("init", "-q", "-b", "local")
        self.write("README.md", "first\n")
        self.git("add", "-A")
        self.git("commit", "-q", "-m", "start")

    def git(self, *args, cwd=None):
        env = {**os.environ, **GIT_ENV}
        out = subprocess.run(["git", *args], cwd=cwd or self.repo, env=env, capture_output=True, text=True)
        self.assertEqual(out.returncode, 0, out.stderr)
        return out.stdout

    def write(self, name, text):
        path = os.path.join(self.repo, name)
        os.makedirs(os.path.dirname(path), exist_ok=True)
        with open(path, "w") as fh:
            fh.write(text)

    def read(self, name):
        with open(os.path.join(self.repo, name)) as fh:
            return fh.read()

    def commit(self, *args, cwd=None):
        env = {**os.environ, **GIT_ENV}
        out = subprocess.run([sys.executable, SCRIPT, *args], cwd=cwd or self.repo, env=env,
                             capture_output=True, text=True)
        self.output = out.stdout
        return out

    def last_message(self):
        return self.git("log", "-1", "--format=%B").strip()

    def test_commits_every_change_with_a_utc_timestamp_and_the_message(self):
        self.write("README.md", "changed\n")
        self.write("docs/new.md", "new\n")

        out = self.commit("some-sprint")

        self.assertEqual(out.returncode, 0, out.stderr)
        self.assertRegex(self.last_message(), SUBJECT)
        self.assertEqual(SUBJECT.match(self.last_message()).group(7), "some-sprint")
        self.assertEqual(self.git("status", "--porcelain"), "")

    def test_the_message_is_only_the_subject(self):
        # No Co-Authored-By or any other trailer.
        self.write("README.md", "changed\n")

        self.commit("some-sprint")

        self.assertEqual(len(self.last_message().splitlines()), 1)

    def test_the_timestamp_is_utc(self):
        self.write("README.md", "changed\n")

        self.commit("some-sprint")

        stamp = "".join(SUBJECT.match(self.last_message()).groups()[:6])
        # The commit's own time, read back in UTC: the same second, or one later
        # if the clock ticked between the stamp and the commit.
        committed = subprocess.run(["git", "log", "-1", "--date=format-local:%Y%m%d%H%M%S", "--format=%cd"],
                                   cwd=self.repo, env={**os.environ, **GIT_ENV, "TZ": "UTC"},
                                   capture_output=True, text=True).stdout.strip()
        self.assertIn(int(committed) - int(stamp), (0, 1))

    def test_bumps_version_json_to_the_commit_timestamp(self):
        self.write("version.json", '{\n\t"version": "1.2.3"\n}\n')
        self.git("add", "-A")
        self.git("commit", "-q", "-m", "version")
        self.write("README.md", "changed\n")

        self.commit("some-sprint")

        stamp = "".join(SUBJECT.match(self.last_message()).groups()[:6])
        self.assertEqual(json.loads(self.read("version.json"))["version"], f"1.2.3.{stamp}")
        self.assertIn("version.json", self.git("show", "--name-only", "--format=", "HEAD"))
        self.assertIn(f"1.2.3.{stamp}", self.output)

    def test_replaces_the_previous_timestamp_and_keeps_other_keys(self):
        self.write("version.json", json.dumps({"version": "0.1.0.20260101000000", "name": "x"}))

        self.commit("some-sprint")

        data = json.loads(self.read("version.json"))
        self.assertRegex(data["version"], r"^0\.1\.0\.\d{14}$")
        self.assertNotEqual(data["version"], "0.1.0.20260101000000")
        self.assertEqual(data["name"], "x")

    def test_uses_the_version_json_at_the_repository_root_from_a_subdirectory(self):
        self.write("version.json", '{"version": "2.0.0"}')
        self.write("sub/file.txt", "x\n")

        out = self.commit("some-sprint", cwd=os.path.join(self.repo, "sub"))

        self.assertEqual(out.returncode, 0, out.stderr)
        self.assertRegex(json.loads(self.read("version.json"))["version"], r"^2\.0\.0\.\d{14}$")
        self.assertEqual(self.git("status", "--porcelain"), "")

    def test_without_version_json_none_is_made(self):
        self.write("README.md", "changed\n")

        self.commit("some-sprint")

        self.assertFalse(os.path.exists(os.path.join(self.repo, "version.json")))

    def test_an_unreadable_version_is_left_alone_with_a_warning(self):
        self.write("version.json", '{"version": "beta"}')

        out = self.commit("some-sprint")

        self.assertEqual(out.returncode, 0, out.stderr)
        self.assertEqual(json.loads(self.read("version.json"))["version"], "beta")
        self.assertIn("version.json", out.stderr)

    def test_never_pushes(self):
        remote = tempfile.mkdtemp()
        self.git("init", "-q", "--bare", cwd=remote)
        self.git("remote", "add", "origin", remote)
        self.git("push", "-q", "origin", "local")
        self.write("README.md", "changed\n")

        self.commit("some-sprint")

        self.assertEqual(self.git("log", "-1", "--format=%s", "local", cwd=remote).strip(), "start")

    def test_refuses_without_a_message(self):
        self.write("README.md", "changed\n")

        for args in ((), ("",), ("  ",)):
            with self.subTest(args=args):
                out = self.commit(*args)
                self.assertEqual(out.returncode, 1)
                self.assertEqual(self.last_message(), "start")

    def test_outside_a_repository_it_fails_without_committing(self):
        out = self.commit("some-sprint", cwd=tempfile.mkdtemp())

        self.assertEqual(out.returncode, 1)

    def test_nothing_to_commit_is_exit_3(self):
        out = self.commit("some-sprint")

        self.assertEqual(out.returncode, 3)


if __name__ == "__main__":
    unittest.main()

"""Core behaviour: config, headers, output, and the exit-code contract."""

import json
import os
import tempfile
import unittest
import urllib.error

from helpers import BASE, ENV, TOKEN, FakeOpener, http_error, run


def write_env_file(text):
    cwd = tempfile.mkdtemp()
    with open(os.path.join(cwd, ".env"), "w") as fh:
        fh.write(text)
    return cwd


class ConfigTest(unittest.TestCase):
    def test_reads_config_from_the_environment(self):
        code, _, _, opener = run(["stories", "list"])
        self.assertEqual(code, 0)
        self.assertEqual(opener.last.full_url, BASE + "/api/agent/v1/projects/memrego/stories")

    def test_falls_back_to_the_env_file_in_the_working_directory(self):
        cwd = write_env_file(
            "# hub settings\n"
            "APP_NAME=Laravel\n"
            "export AGILE_AGENTIC_API_URL=https://from-file.test\n"
            'AGILE_AGENTIC_ACCESS_TOKEN="file-token"\n'
            "AGILE_AGENTIC_PROJECT='file-project'  # trailing comment\n"
        )
        code, _, _, opener = run(["stories", "list"], env={}, cwd=cwd)
        self.assertEqual(code, 0)
        self.assertEqual(opener.last.full_url, "https://from-file.test/api/agent/v1/projects/file-project/stories")
        self.assertEqual(opener.last.get_header("Authorization"), "Bearer file-token")

    def test_environment_wins_over_the_env_file(self):
        cwd = write_env_file("AGILE_AGENTIC_PROJECT=file-project\n")
        _, _, _, opener = run(["stories", "list"], cwd=cwd)
        self.assertIn("/projects/memrego/", opener.last.full_url)

    def test_project_option_wins_over_both(self):
        cwd = write_env_file("AGILE_AGENTIC_PROJECT=file-project\n")
        _, _, _, opener = run(["stories", "list", "--project", "other"], cwd=cwd)
        self.assertIn("/projects/other/", opener.last.full_url)

    def test_trailing_slash_on_the_base_url_is_ignored(self):
        env = dict(ENV, AGILE_AGENTIC_API_URL=BASE + "/")
        _, _, _, opener = run(["whoami"], env=env)
        self.assertEqual(opener.last.full_url, BASE + "/api/agent/v1/whoami")

    def test_missing_token_exits_6_and_names_the_variable(self):
        env = dict(ENV)
        del env["AGILE_AGENTIC_ACCESS_TOKEN"]
        code, out, err, opener = run(["stories", "list"], env=env)
        self.assertEqual(code, 6)
        self.assertIn("AGILE_AGENTIC_ACCESS_TOKEN", err)
        self.assertEqual(out, "")
        self.assertEqual(opener.requests, [])

    def test_missing_url_exits_6(self):
        env = dict(ENV)
        del env["AGILE_AGENTIC_API_URL"]
        code, _, err, _ = run(["whoami"], env=env)
        self.assertEqual(code, 6)
        self.assertIn("AGILE_AGENTIC_API_URL", err)

    def test_a_plain_http_url_is_refused_before_the_token_is_sent(self):
        env = dict(ENV, AGILE_AGENTIC_API_URL="http://hub.example.com")
        code, out, err, opener = run(["whoami"], env=env)
        self.assertEqual(code, 6)
        self.assertIn("https", err)
        self.assertNotIn(TOKEN, err)
        self.assertEqual(out, "")
        self.assertEqual(opener.requests, [])

    def test_plain_http_to_localhost_is_allowed(self):
        for host in ("http://localhost:8050", "http://127.0.0.1:8050", "http://[::1]:8050"):
            env = dict(ENV, AGILE_AGENTIC_API_URL=host)
            code, _, _, opener = run(["whoami"], env=env)
            self.assertEqual(code, 0, host)
            self.assertEqual(opener.last.full_url, host + "/api/agent/v1/whoami")

    def test_missing_project_exits_6_for_project_commands(self):
        env = dict(ENV)
        del env["AGILE_AGENTIC_PROJECT"]
        code, _, err, _ = run(["stories", "list"], env=env)
        self.assertEqual(code, 6)
        self.assertIn("AGILE_AGENTIC_PROJECT", err)
        self.assertIn("--project", err)

    def test_whoami_needs_no_project(self):
        env = dict(ENV)
        del env["AGILE_AGENTIC_PROJECT"]
        code, _, _, _ = run(["whoami"], env=env)
        self.assertEqual(code, 0)


class RequestTest(unittest.TestCase):
    def test_sends_bearer_token_and_accepts_json(self):
        _, _, _, opener = run(["whoami"])
        self.assertEqual(opener.last.get_header("Authorization"), "Bearer " + TOKEN)
        self.assertEqual(opener.last.get_header("Accept"), "application/json")

    def test_sends_a_json_content_type_only_with_a_body(self):
        _, _, _, opener = run(["whoami"])
        self.assertIsNone(opener.last.get_header("Content-type"))

        _, _, _, opener = run(["submissions", "create", "--type", "bug", "--title", "Broken"])
        self.assertEqual(opener.last.get_header("Content-type"), "application/json")

    def test_escapes_path_segments(self):
        _, _, _, opener = run(["stories", "show", "a/b c"])
        self.assertTrue(opener.last.full_url.endswith("/stories/a%2Fb%20c"))


class OutputTest(unittest.TestCase):
    def test_prints_the_api_json_and_exits_0(self):
        payload = {"data": [{"slug": "one"}]}
        code, out, err, _ = run(["stories", "list"], opener=FakeOpener((200, payload)))
        self.assertEqual(code, 0)
        self.assertEqual(json.loads(out), payload)
        self.assertEqual(err, "")

    def test_no_content_prints_nothing_and_exits_0(self):
        code, out, _, _ = run(["stories", "delete", "one"], opener=FakeOpener((204, None)))
        self.assertEqual(code, 0)
        self.assertEqual(out, "")


class ExitCodeTest(unittest.TestCase):
    def assert_exit(self, error, expected):
        code, out, err, _ = run(["stories", "list"], opener=FakeOpener(error))
        self.assertEqual(code, expected)
        self.assertEqual(out, "")
        self.assertTrue(err.strip(), "an error must explain itself on stderr")
        return err

    def test_401_exits_2(self):
        err = self.assert_exit(http_error(401, {"message": "Unauthenticated."}), 2)
        self.assertIn("Unauthenticated.", err)

    def test_403_exits_3(self):
        err = self.assert_exit(http_error(403, {"message": "This action is unauthorized."}), 3)
        self.assertIn("403", err)

    def test_404_exits_4(self):
        self.assert_exit(http_error(404, {"message": "Not Found"}), 4)

    def test_422_exits_5_and_lists_the_field_errors(self):
        err = self.assert_exit(http_error(422, {
            "message": "The title field is required.",
            "errors": {"title": ["The title field is required."], "slug": ["The slug has already been taken."]},
        }), 5)
        self.assertIn("title: The title field is required.", err)
        self.assertIn("slug: The slug has already been taken.", err)

    def test_other_http_errors_exit_1(self):
        self.assert_exit(http_error(500, {"message": "Server Error"}), 1)

    def test_an_error_body_that_is_not_json_still_reports_the_status(self):
        import io
        error = urllib.error.HTTPError(BASE, 502, "Bad Gateway", {}, io.BytesIO(b"<html>"))
        err = self.assert_exit(error, 1)
        self.assertIn("502", err)

    def test_unreachable_server_exits_7(self):
        err = self.assert_exit(urllib.error.URLError("Connection refused"), 7)
        self.assertIn(BASE, err)

    def test_unknown_command_exits_non_zero(self):
        code, _, _, _ = run(["stories", "explode"])
        self.assertNotEqual(code, 0)


class TokenSecrecyTest(unittest.TestCase):
    """The token must never reach stdout or stderr, on any path."""

    def assert_secret(self, argv, opener=None, env=None):
        _, out, err, _ = run(argv, opener=opener, env=env)
        self.assertNotIn(TOKEN, out)
        self.assertNotIn(TOKEN, err)
        self.assertNotIn("s3cr3t", out + err)

    def test_success_output(self):
        self.assert_secret(["whoami"], FakeOpener((200, {"abilities": ["project:x"], "echo": TOKEN})))

    def test_http_error_that_echoes_the_token(self):
        self.assert_secret(["whoami"], FakeOpener(http_error(401, {"message": "Bad token " + TOKEN})))

    def test_network_error_that_mentions_the_token(self):
        self.assert_secret(["whoami"], FakeOpener(urllib.error.URLError("refused " + TOKEN)))

    def test_config_error(self):
        env = dict(ENV)
        del env["AGILE_AGENTIC_API_URL"]
        self.assert_secret(["whoami"], env=env)


if __name__ == "__main__":
    unittest.main()

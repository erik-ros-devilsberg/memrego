"""Each command builds the right method, path, query and body."""

import contextlib
import io
import json
import os
import tempfile
import unittest
from urllib.parse import parse_qs, urlsplit

from helpers import FakeOpener, run

PROJECT = "/api/agent/v1/projects/memrego"


class CommandCase(unittest.TestCase):
    def call(self, *argv, opener=None):
        code, _, err, opener = run(list(argv), opener=opener)
        self.assertEqual(code, 0, err)
        return opener

    def assert_request(self, opener, method, path, body=None, query=None):
        request = opener.last
        url = urlsplit(request.full_url)
        self.assertEqual(request.get_method(), method)
        self.assertEqual(url.path, path)
        self.assertEqual(parse_qs(url.query), query or {})
        self.assertEqual(opener.last_json(), body)


class WhoamiTest(CommandCase):
    def test_whoami(self):
        self.assert_request(self.call("whoami"), "GET", "/api/agent/v1/whoami")


class SubmissionsTest(CommandCase):
    def test_list(self):
        self.assert_request(self.call("submissions", "list"), "GET", PROJECT + "/submissions")

    def test_list_filters_and_searches(self):
        opener = self.call("submissions", "list", "--status", "new", "--type", "bug", "--search", "login")
        self.assert_request(opener, "GET", PROJECT + "/submissions",
                            query={"status": ["new"], "type": ["bug"], "q": ["login"]})

    def test_show(self):
        self.assert_request(self.call("submissions", "show", "7"), "GET", PROJECT + "/submissions/7")

    def test_create(self):
        opener = self.call("submissions", "create", "--type", "feature", "--title", "Dark mode", "--body", "Please")
        self.assert_request(opener, "POST", PROJECT + "/submissions",
                            body={"type": "feature", "title": "Dark mode", "body": "Please"})

    def test_create_sends_only_given_options(self):
        opener = self.call("submissions", "create", "--type", "bug", "--title", "Broken")
        self.assertEqual(opener.last_json(), {"type": "bug", "title": "Broken"})

    def test_update_edits_content_only(self):
        opener = self.call("submissions", "update", "7", "--title", "Clearer", "--type", "bug")
        self.assert_request(opener, "PATCH", PROJECT + "/submissions/7",
                            body={"title": "Clearer", "type": "bug"})

    def test_update_has_no_triage_options(self):
        for flag in (["--status", "promoted"], ["--story-id", "12"], ["--unlink-story"]):
            code, _, _, _ = run(["submissions", "update", "7", *flag])
            self.assertNotEqual(code, 0, flag)

    def test_attach(self):
        opener = self.call("submissions", "attach", "7", "--story-id", "12")
        self.assert_request(opener, "PUT", PROJECT + "/submissions/7/story", body={"user_story_id": 12})

    def test_detach(self):
        self.assert_request(self.call("submissions", "detach", "7"), "DELETE", PROJECT + "/submissions/7/story")

    def test_decline(self):
        self.assert_request(self.call("submissions", "decline", "7"), "POST", PROJECT + "/submissions/7/decline")

    def test_decline_with_a_reason(self):
        opener = self.call("submissions", "decline", "7", "--reason", "Out of scope")
        self.assert_request(opener, "POST", PROJECT + "/submissions/7/decline", body={"reason": "Out of scope"})

    def test_list_active(self):
        opener = self.call("submissions", "list", "--status", "active")
        self.assert_request(opener, "GET", PROJECT + "/submissions", query={"status": ["active"]})

    def test_list_stories_filtered(self):
        opener = self.call("stories", "list", "--status", "active", "--search", "board")
        self.assert_request(opener, "GET", PROJECT + "/stories", query={"status": ["active"], "q": ["board"]})

    def test_reopen(self):
        self.assert_request(self.call("submissions", "reopen", "7"), "POST", PROJECT + "/submissions/7/reopen")

    def test_done(self):
        self.assert_request(self.call("submissions", "done", "7"), "POST", PROJECT + "/submissions/7/done")

    def test_comments(self):
        self.assert_request(self.call("submissions", "comments", "7"), "GET", PROJECT + "/submissions/7/comments")

    def test_delete(self):
        opener = self.call("submissions", "delete", "7", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/submissions/7")

    def test_images_add_uploads_the_file_as_multipart(self):
        cwd = tempfile.mkdtemp()
        with open(os.path.join(cwd, "shot.png"), "wb") as fh:
            fh.write(b"\x89PNG-bytes")

        code, _, err, opener = run(["submissions", "images", "add", "7", "shot.png"], cwd=cwd)

        self.assertEqual(code, 0, err)
        request = opener.last
        self.assertEqual(request.get_method(), "POST")
        self.assertEqual(urlsplit(request.full_url).path, PROJECT + "/submissions/7/images")
        content_type = request.get_header("Content-type")
        self.assertTrue(content_type.startswith("multipart/form-data; boundary="))
        boundary = content_type.split("boundary=")[1]
        self.assertIn(b'name="image"; filename="shot.png"', request.data)
        self.assertIn(b"Content-Type: image/png\r\n\r\n\x89PNG-bytes\r\n--" + boundary.encode() + b"--", request.data)

    def test_images_add_reports_a_missing_file(self):
        code, _, err, opener = run(["submissions", "images", "add", "7", "nope.png"])

        self.assertEqual(code, 1)
        self.assertIn("Could not read", err)
        self.assertEqual(opener.requests, [])

    def test_images_get_saves_the_file_with_the_token(self):
        cwd = tempfile.mkdtemp()
        opener = FakeOpener((200, None))
        opener.raw = b"RIFF-webp-bytes"

        code, out, err, opener = run(["submissions", "images", "get", "7", "3", "shot.webp"], opener=opener, cwd=cwd)

        self.assertEqual(code, 0, err)
        self.assert_request(opener, "GET", PROJECT + "/submissions/7/images/3")
        with open(os.path.join(cwd, "shot.webp"), "rb") as fh:
            self.assertEqual(fh.read(), b"RIFF-webp-bytes")
        self.assertEqual(json.loads(out), {"saved": "shot.webp", "bytes": 15})

    def test_images_remove(self):
        opener = self.call("submissions", "images", "remove", "7", "3", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/submissions/7/images/3")


class StoriesTest(CommandCase):
    def test_list(self):
        self.assert_request(self.call("stories", "list"), "GET", PROJECT + "/stories")

    def test_show(self):
        self.assert_request(self.call("stories", "show", "login"), "GET", PROJECT + "/stories/login")

    def test_create(self):
        opener = self.call("stories", "create", "--slug", "login", "--title", "Login", "--description", "Why",
                           "--criterion", "Works", "--criterion", "Is fast", "--status", "backlog")
        self.assert_request(opener, "POST", PROJECT + "/stories", body={
            "slug": "login", "title": "Login", "description": "Why",
            "acceptance_criteria": ["Works", "Is fast"], "status": "backlog",
        })

    def test_update_replaces_or_clears_the_criteria(self):
        opener = self.call("stories", "update", "login", "--criterion", "Works")
        self.assert_request(opener, "PATCH", PROJECT + "/stories/login", body={"acceptance_criteria": ["Works"]})
        opener = self.call("stories", "update", "login", "--no-criteria")
        self.assert_request(opener, "PATCH", PROJECT + "/stories/login", body={"acceptance_criteria": []})

    def test_comments_are_listed_and_added(self):
        opener = self.call("stories", "comments", "login")
        self.assert_request(opener, "GET", PROJECT + "/stories/login/comments")
        opener = self.call("stories", "comment", "login", "--body", "Which endpoint?")
        self.assert_request(opener, "POST", PROJECT + "/stories/login/comments", body={"body": "Which endpoint?"})

    def test_criteria_as_text_are_gone(self):
        code, _, _, _ = run(["stories", "create", "--slug", "a", "--title", "A", "--acceptance-criteria", "- works"])
        self.assertNotEqual(code, 0)

    def test_update(self):
        opener = self.call("stories", "update", "login", "--new-slug", "sign-in", "--status", "done", "--reopen")
        self.assert_request(opener, "PATCH", PROJECT + "/stories/login",
                            body={"slug": "sign-in", "status": "done", "reopen": True})

    def test_delete(self):
        opener = self.call("stories", "delete", "login", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/stories/login")


class SprintsTest(CommandCase):
    def test_list(self):
        self.assert_request(self.call("sprints", "list"), "GET", PROJECT + "/sprints")

    def test_show(self):
        self.assert_request(self.call("sprints", "show", "hub-cli"), "GET", PROJECT + "/sprints/hub-cli")

    def test_create(self):
        opener = self.call("sprints", "create", "--slug", "hub-cli", "--name", "Hub CLI", "--goal", "A client",
                           "--start", "2026-09-28", "--end", "2026-10-02",
                           "--risks", "Few", "--status", "planned",
                           "--story", "40-agent-skills", "--story", "41-more")
        self.assert_request(opener, "POST", PROJECT + "/sprints", body={
            "slug": "hub-cli", "name": "Hub CLI", "goal": "A client", "risks": "Few", "status": "planned",
            "start_date": "2026-09-28", "end_date": "2026-10-02",
            "stories": ["40-agent-skills", "41-more"],
        })

    def test_sprint_criteria_are_gone(self):
        # The project's Definition of Done replaced them.
        for option in ("--criterion", "--done-criterion"):
            code, _, _, _ = run(["sprints", "update", "hub-cli", option, "One"])
            self.assertNotEqual(code, 0)

    def test_update(self):
        opener = self.call("sprints", "update", "hub-cli", "--new-slug", "hub-client", "--status", "in_progress")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli",
                            body={"slug": "hub-client", "status": "in_progress"})

    def test_move_confirms_taking_stories_out_of_a_proposed_sprint(self):
        opener = self.call("sprints", "create", "--slug", "next", "--name", "Next", "--start", "2026-12-07",
                           "--end", "2026-12-11", "--story", "41-more", "--move")
        self.assertTrue(opener.last_json()["move"])
        opener = self.call("sprints", "update", "hub-cli", "--story", "41-more", "--move")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli", body={"stories": ["41-more"], "move": True})
        opener = self.call("sprints", "update", "hub-cli", "--story", "41-more")
        self.assertNotIn("move", opener.last_json())

    def test_update_one_date(self):
        opener = self.call("sprints", "update", "hub-cli", "--end", "2026-10-09")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli", body={"end_date": "2026-10-09"})

    def test_delete(self):
        opener = self.call("sprints", "delete", "hub-cli", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/sprints/hub-cli")

    def test_comments_are_listed_and_added(self):
        opener = self.call("sprints", "comments", "hub-cli")
        self.assert_request(opener, "GET", PROJECT + "/sprints/hub-cli/comments")
        opener = self.call("sprints", "comment", "hub-cli", "--body", "All done")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/comments", body={"body": "All done"})


class WorkPackagesTest(CommandCase):
    def test_list_project_wide(self):
        self.assert_request(self.call("work-packages", "list"), "GET", PROJECT + "/work-packages")

    def test_list_mine_by_status(self):
        opener = self.call("work-packages", "list", "--mine", "--status", "open,in_progress")
        self.assert_request(opener, "GET", PROJECT + "/work-packages",
                            query={"assignee": ["me"], "status": ["open,in_progress"]})

    def test_show_one(self):
        opener = self.call("work-packages", "show", "hub-cli", "3")
        self.assert_request(opener, "GET", PROJECT + "/sprints/hub-cli/work-packages/3")

    def test_list_one_sprint(self):
        opener = self.call("work-packages", "list", "--sprint", "hub-cli")
        self.assert_request(opener, "GET", PROJECT + "/sprints/hub-cli/work-packages")

    def test_sprint_list_rejects_the_project_wide_filters(self):
        code, _, err, opener = run(["work-packages", "list", "--sprint", "hub-cli", "--mine"])
        self.assertEqual(code, 1)
        self.assertIn("--sprint", err)
        self.assertEqual(opener.requests, [])

    def test_create(self):
        opener = self.call("work-packages", "create", "hub-cli", "--title", "Write tests")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/work-packages", body={"title": "Write tests"})

    def test_update(self):
        opener = self.call("work-packages", "update", "hub-cli", "3", "--status", "done")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3", body={"status": "done"})

    def test_delete(self):
        opener = self.call("work-packages", "delete", "hub-cli", "3", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/sprints/hub-cli/work-packages/3")

    def test_assign_to_a_user(self):
        opener = self.call("work-packages", "assign", "hub-cli", "3", "--user", "5")
        self.assert_request(opener, "PUT", PROJECT + "/sprints/hub-cli/work-packages/3/assignee", body={"user_id": 5})

    def test_assign_to_me_looks_up_my_id(self):
        opener = FakeOpener((200, {"id": 9, "name": "Erik"}), (200, {"data": {}}))
        self.call("work-packages", "assign", "hub-cli", "3", "--me", opener=opener)
        self.assertEqual(opener.requests[0].full_url, "https://hub.test/api/agent/v1/whoami")
        self.assert_request(opener, "PUT", PROJECT + "/sprints/hub-cli/work-packages/3/assignee", body={"user_id": 9})

    def test_unassign(self):
        opener = self.call("work-packages", "assign", "hub-cli", "3", "--unassign")
        self.assertEqual(opener.last_json(), {"user_id": None})

    def test_assign_needs_exactly_one_target(self):
        code, _, _, opener = run(["work-packages", "assign", "hub-cli", "3"])
        self.assertNotEqual(code, 0)
        self.assertEqual(opener.requests, [])


class WorkPackageDetailsTest(CommandCase):
    def test_create_with_details(self):
        opener = self.call("work-packages", "create", "hub-cli", "--title", "Modal", "--description", "Why",
                           "--item", "Open it", "--done-item", "Plan it", "--item", "Close it", "--module", "sprints")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/work-packages", body={
            "title": "Modal",
            "description": "Why",
            "checklist": [
                {"text": "Open it", "done": False},
                {"text": "Plan it", "done": True},
                {"text": "Close it", "done": False},
            ],
            "module": "sprints",
        })

    def test_names_its_repository(self):
        opener = self.call("work-packages", "create", "hub-cli", "--title", "Modal", "--repo", "api")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/work-packages", body={"title": "Modal", "repository": "api"})

        opener = self.call("work-packages", "update", "hub-cli", "3", "--repo", "web")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3", body={"repository": "web"})

    def test_update_clears_details(self):
        opener = self.call("work-packages", "update", "hub-cli", "3", "--no-checklist", "--no-module", "--no-description")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3",
                            body={"checklist": [], "module": None, "description": None})

    def test_done_names_who_did_it(self):
        opener = self.call("work-packages", "update", "hub-cli", "3", "--status", "done", "--assignee", "5")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3",
                            body={"status": "done", "assignee_id": 5})

    def test_done_by_me_looks_up_my_id(self):
        opener = FakeOpener((200, {"id": 9, "name": "Erik"}), (200, {"data": {}}))
        self.call("work-packages", "update", "hub-cli", "3", "--status", "done", "--done-by-me", opener=opener)
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3",
                            body={"status": "done", "assignee_id": 9})

    def test_comments_are_listed_and_added(self):
        opener = self.call("work-packages", "comments", "hub-cli", "3")
        self.assert_request(opener, "GET", PROJECT + "/sprints/hub-cli/work-packages/3/comments")
        opener = self.call("work-packages", "comment", "hub-cli", "3", "--body", "Takes a slug")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/work-packages/3/comments",
                            body={"body": "Takes a slug"})


class ChatTest(CommandCase):
    def test_read_takes_what_came_since_the_last_turn(self):
        opener = self.call("chat", "read")
        self.assert_request(opener, "GET", PROJECT + "/chat")

    def test_read_all_takes_the_history(self):
        opener = self.call("chat", "read", "--all")
        self.assert_request(opener, "GET", PROJECT + "/chat", query={"all": ["1"]})

    def test_post_reports_progress(self):
        opener = self.call("chat", "post", "--body", "Work package 3 done")
        self.assert_request(opener, "POST", PROJECT + "/chat", body={"body": "Work package 3 done"})

    def test_the_help_speaks_of_the_projects_one_chat(self):
        # argparse prints --help to the real stdout.
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            run(["chat", "--help"])
        self.assertIn("the project's chat", out.getvalue())
        self.assertNotIn("your human", out.getvalue())


class RepositoriesTest(CommandCase):
    def test_list(self):
        opener = self.call("repositories", "list")
        self.assert_request(opener, "GET", PROJECT + "/repositories")


class ModuleTagsTest(CommandCase):
    def test_list(self):
        opener = self.call("module-tags", "list")
        self.assert_request(opener, "GET", PROJECT + "/module-tags")

    def test_set_replaces_the_list(self):
        opener = self.call("module-tags", "set", "--tag", "api", "--tag", "sprints")
        self.assert_request(opener, "PUT", PROJECT + "/module-tags", body={"items": ["api", "sprints"]})

    def test_set_none_clears_them(self):
        opener = self.call("module-tags", "set", "--none")
        self.assert_request(opener, "PUT", PROJECT + "/module-tags", body={"items": []})


class DefinitionOfDoneTest(CommandCase):
    def test_list(self):
        opener = self.call("definition-of-done", "list")
        self.assert_request(opener, "GET", PROJECT + "/definition-of-done")

    def test_set_replaces_the_list(self):
        opener = self.call("definition-of-done", "set", "--item", "Tests pass", "--item", "Docs updated")
        self.assert_request(opener, "PUT", PROJECT + "/definition-of-done", body={"items": ["Tests pass", "Docs updated"]})

    def test_set_none_clears_it(self):
        opener = self.call("definition-of-done", "set", "--none")
        self.assert_request(opener, "PUT", PROJECT + "/definition-of-done", body={"items": []})


if __name__ == "__main__":
    unittest.main()

    def test_create_linked_to_a_story(self):
        opener = self.call("work-packages", "create", "hub-cli", "--title", "Write tests", "--story", "41-login")
        self.assert_request(opener, "POST", PROJECT + "/sprints/hub-cli/work-packages",
                            body={"title": "Write tests", "story": "41-login"})

    def test_update_changes_or_clears_the_story(self):
        opener = self.call("work-packages", "update", "hub-cli", "3", "--story", "42-signup")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3", body={"story": "42-signup"})
        opener = self.call("work-packages", "update", "hub-cli", "3", "--no-story")
        self.assert_request(opener, "PATCH", PROJECT + "/sprints/hub-cli/work-packages/3", body={"story": None})

    def test_the_old_tasks_command_is_gone(self):
        code, _, _, _ = run(["tasks", "list"])
        self.assertNotEqual(code, 0)


class RoadmapsTest(CommandCase):
    def test_list(self):
        self.assert_request(self.call("roadmaps", "list"), "GET", PROJECT + "/roadmaps")

    def test_show(self):
        self.assert_request(self.call("roadmaps", "show", "4"), "GET", PROJECT + "/roadmaps/4")

    def test_create(self):
        opener = self.call("roadmaps", "create", "--name", "Plan A", "--description", "Fast")
        self.assert_request(opener, "POST", PROJECT + "/roadmaps", body={"name": "Plan A", "description": "Fast"})

    def test_update_sends_only_given_options(self):
        opener = self.call("roadmaps", "update", "4", "--name", "Plan B")
        self.assert_request(opener, "PATCH", PROJECT + "/roadmaps/4", body={"name": "Plan B"})

    def test_update_clears_the_description(self):
        opener = self.call("roadmaps", "update", "4", "--no-description")
        self.assert_request(opener, "PATCH", PROJECT + "/roadmaps/4", body={"description": None})

    def test_delete(self):
        opener = self.call("roadmaps", "delete", "4", opener=FakeOpener((204, None)))
        self.assert_request(opener, "DELETE", PROJECT + "/roadmaps/4")

    def test_there_is_no_choose(self):
        code, _, _, opener = run(["roadmaps", "choose", "4"])
        self.assertEqual(code, 1)
        self.assertEqual(opener.requests, [])


class MilestonesTest(CommandCase):
    def test_add(self):
        opener = self.call("milestones", "add", "4", "--title", "Beta", "--target-date", "2027-01-15")
        self.assert_request(opener, "POST", PROJECT + "/roadmaps/4/milestones",
                            body={"title": "Beta", "target_date": "2027-01-15"})

    def test_update(self):
        opener = self.call("milestones", "update", "9", "--title", "Public beta", "--description", "Open to all")
        self.assert_request(opener, "PATCH", PROJECT + "/milestones/9",
                            body={"title": "Public beta", "description": "Open to all"})

    def test_update_clears_the_description_and_date(self):
        opener = self.call("milestones", "update", "9", "--no-description", "--no-target-date")
        self.assert_request(opener, "PATCH", PROJECT + "/milestones/9",
                            body={"description": None, "target_date": None})

    def test_update_marks_it_reached_and_takes_the_mark_off(self):
        opener = self.call("milestones", "update", "9", "--reached")
        self.assert_request(opener, "PATCH", PROJECT + "/milestones/9", body={"reached": True})
        opener = self.call("milestones", "update", "9", "--not-reached")
        self.assert_request(opener, "PATCH", PROJECT + "/milestones/9", body={"reached": False})

    def test_order(self):
        opener = self.call("milestones", "order", "4", "--id", "9", "--id", "7")
        self.assert_request(opener, "PUT", PROJECT + "/roadmaps/4/milestones/order", body={"ids": [9, 7]})

    def test_delete(self):
        opener = self.call("milestones", "delete", "9")
        self.assert_request(opener, "DELETE", PROJECT + "/milestones/9")

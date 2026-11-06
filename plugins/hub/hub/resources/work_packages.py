"""`hub work-packages ...`: a sprint's work packages. The project-wide list is
how an agent finds its human's work (`--mine`); the rest address one work
package in one sprint. `show` reads one in full: the sprint read (`sprints show`)
carries work packages as references only. A work package has a title, a description, a checklist
and one of the project's module tags, can link to one of its sprint's stories,
and carries comments."""

from ..core import HubError
from . import add_action, add_resource, body_from


def list_(client, args):
    if args.sprint:
        if args.mine or args.status:
            raise HubError("--mine and --status only filter the project-wide list; drop --sprint to use them.")
        return client.request("GET", client.project_path("sprints", args.sprint, "work-packages"))

    query = {}
    if args.mine:
        query["assignee"] = "me"
    if args.status:
        query["status"] = args.status
    return client.request("GET", client.project_path("work-packages"), query=query)


def show(client, args):
    return client.request("GET", client.project_path("sprints", args.sprint, "work-packages", args.id))


def body(args):
    data = body_from(args, {"title": "title", "description": "description", "checklist": "checklist",
                            "module": "module", "story": "story", "repo": "repository"})
    if getattr(args, "no_story", False):
        data["story"] = None
    if getattr(args, "no_description", False):
        data["description"] = None
    if getattr(args, "no_checklist", False):
        data["checklist"] = []
    if getattr(args, "no_module", False):
        data["module"] = None
    return data


def create(client, args):
    return client.request("POST", client.project_path("sprints", args.sprint, "work-packages"), body=body(args))


def update(client, args):
    data = body(args)
    data.update(body_from(args, {"status": "status", "assignee": "assignee_id"}))
    if args.done_by_me:
        data["assignee_id"] = client.request("GET", "/whoami")["id"]
    return client.request("PATCH", client.project_path("sprints", args.sprint, "work-packages", args.id), body=data)


def delete(client, args):
    return client.request("DELETE", client.project_path("sprints", args.sprint, "work-packages", args.id))


def assign(client, args):
    if args.me:
        user_id = client.request("GET", "/whoami")["id"]
    else:
        user_id = args.user  # None when --unassign
    path = client.project_path("sprints", args.sprint, "work-packages", args.id, "assignee")
    return client.request("PUT", path, body={"user_id": user_id})


def comments(client, args):
    return client.request("GET", client.project_path("sprints", args.sprint, "work-packages", args.id, "comments"))


def comment(client, args):
    path = client.project_path("sprints", args.sprint, "work-packages", args.id, "comments")
    return client.request("POST", path, body={"body": args.body})


def add_details(parser):
    """The options create and update share. --item and --done-item build the
    checklist in the order given, and replace the whole list on update."""
    description = parser.add_mutually_exclusive_group()
    description.add_argument("--description", help="markdown")
    description.add_argument("--no-description", action="store_true", help="clear the description")
    parser.add_argument("--item", dest="checklist", action="append", type=lambda text: {"text": text, "done": False},
                           metavar="TEXT", help="a checklist item, not done (repeatable)")
    parser.add_argument("--done-item", dest="checklist", action="append", type=lambda text: {"text": text, "done": True},
                           metavar="TEXT", help="a checklist item, done (repeatable)")
    parser.add_argument("--no-checklist", action="store_true", help="clear the checklist")
    module = parser.add_mutually_exclusive_group()
    module.add_argument("--module", metavar="TAG", help="one of the project's module tags")
    module.add_argument("--no-module", action="store_true", help="clear the module tag")
    parser.add_argument("--repo", metavar="NAME", help="one of the project's repositories")


def add_target(parser):
    parser.add_argument("sprint", help="sprint slug")
    parser.add_argument("id", type=int, help="work package id")


def register(resources, common):
    actions = add_resource(resources, "work-packages", "a sprint's work packages")

    parser = add_action(actions, common, "list", "list work packages, project-wide or for one sprint", list_)
    parser.add_argument("--sprint", metavar="SLUG", help="only this sprint's work packages (no filters)")
    parser.add_argument("--mine", action="store_true", help="only work packages assigned to the token's owner")
    parser.add_argument("--status", help="comma-separated, e.g. open,in_progress")

    parser = add_action(actions, common, "show", "show one work package in full: description, checklist, comment count", show)
    add_target(parser)

    parser = add_action(actions, common, "create", "add a work package to a sprint", create)
    parser.add_argument("sprint", help="sprint slug")
    parser.add_argument("--title", required=True)
    parser.add_argument("--story", metavar="SLUG", help="the sprint story it delivers")
    add_details(parser)

    parser = add_action(actions, common, "update", "edit a work package or move its status", update)
    add_target(parser)
    parser.add_argument("--title")
    parser.add_argument("--status", help="open, in_progress or done")
    done_by = parser.add_mutually_exclusive_group()
    done_by.add_argument("--assignee", type=int, metavar="ID", help="with --status done: who did it, when nobody holds it")
    done_by.add_argument("--done-by-me", action="store_true", help="with --status done: the token's owner did it")
    add_details(parser)
    story = parser.add_mutually_exclusive_group()
    story.add_argument("--story", metavar="SLUG", help="link it to this sprint story")
    story.add_argument("--no-story", action="store_true", help="remove the story link")

    parser = add_action(actions, common, "delete", "delete a work package", delete)
    add_target(parser)

    parser = add_action(actions, common, "assign", "claim, hand over or release a work package", assign)
    add_target(parser)
    target = parser.add_mutually_exclusive_group(required=True)
    target.add_argument("--me", action="store_true", help="assign to the token's owner")
    target.add_argument("--user", type=int, metavar="ID", help="assign to this user id")
    target.add_argument("--unassign", action="store_true", help="release the work package")

    parser = add_action(actions, common, "comments", "list a work package's comments, oldest first", comments)
    add_target(parser)

    parser = add_action(actions, common, "comment", "add a comment to a work package", comment)
    add_target(parser)
    parser.add_argument("--body", required=True)

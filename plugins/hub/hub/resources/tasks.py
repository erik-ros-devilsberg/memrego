"""`hub tasks ...`: sprint tasks. The project-wide list is how an agent finds
its human's work (`--mine`); the rest address one task in one sprint."""

from ..core import HubError
from . import add_action, add_resource, body_from


def list_(client, args):
    if args.sprint:
        if args.mine or args.status:
            raise HubError("--mine and --status only filter the project-wide list; drop --sprint to use them.")
        return client.request("GET", client.project_path("sprints", args.sprint, "tasks"))

    query = {}
    if args.mine:
        query["assignee"] = "me"
    if args.status:
        query["status"] = args.status
    return client.request("GET", client.project_path("tasks"), query=query)


def create(client, args):
    return client.request("POST", client.project_path("sprints", args.sprint, "tasks"), body={"text": args.text})


def update(client, args):
    body = body_from(args, {"text": "text", "status": "status"})
    return client.request("PATCH", client.project_path("sprints", args.sprint, "tasks", args.task), body=body)


def delete(client, args):
    return client.request("DELETE", client.project_path("sprints", args.sprint, "tasks", args.task))


def assign(client, args):
    if args.me:
        user_id = client.request("GET", "/whoami")["id"]
    else:
        user_id = args.user  # None when --unassign
    path = client.project_path("sprints", args.sprint, "tasks", args.task, "assignee")
    return client.request("PUT", path, body={"user_id": user_id})


def add_target(parser):
    parser.add_argument("sprint", help="sprint slug")
    parser.add_argument("task", type=int, help="task id")


def register(resources, common):
    actions = add_resource(resources, "tasks", "sprint tasks")

    parser = add_action(actions, common, "list", "list tasks, project-wide or for one sprint", list_)
    parser.add_argument("--sprint", metavar="SLUG", help="only this sprint's tasks (no filters)")
    parser.add_argument("--mine", action="store_true", help="only tasks assigned to the token's owner")
    parser.add_argument("--status", help="comma-separated, e.g. open,in_progress")

    parser = add_action(actions, common, "create", "add a task to a sprint", create)
    parser.add_argument("sprint", help="sprint slug")
    parser.add_argument("--text", required=True)

    parser = add_action(actions, common, "update", "edit a task or move its status", update)
    add_target(parser)
    parser.add_argument("--text")
    parser.add_argument("--status", help="open, in_progress or done")

    parser = add_action(actions, common, "delete", "delete a task", delete)
    add_target(parser)

    parser = add_action(actions, common, "assign", "claim, hand over or release a task", assign)
    add_target(parser)
    target = parser.add_mutually_exclusive_group(required=True)
    target.add_argument("--me", action="store_true", help="assign to the token's owner")
    target.add_argument("--user", type=int, metavar="ID", help="assign to this user id")
    target.add_argument("--unassign", action="store_true", help="release the task")

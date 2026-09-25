"""`hub submissions ...`: requests (bugs and features) filed against a project."""

from . import add_action, add_resource, body_from

FIELDS = {"type": "type", "title": "title", "body": "body"}


def list_(client, args):
    return client.request("GET", client.project_path("submissions"))


def show(client, args):
    return client.request("GET", client.project_path("submissions", args.id))


def create(client, args):
    return client.request("POST", client.project_path("submissions"), body=body_from(args, FIELDS))


def update(client, args):
    body = body_from(args, dict(FIELDS, status="status", story_id="user_story_id"))
    if args.unlink_story:
        body["user_story_id"] = None
    return client.request("PATCH", client.project_path("submissions", args.id), body=body)


def delete(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id))


def register(resources, common):
    actions = add_resource(resources, "submissions", "requests filed against the project")

    add_action(actions, common, "list", "list the project's submissions", list_)

    parser = add_action(actions, common, "show", "show one submission", show)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "create", "file a bug or feature request", create)
    parser.add_argument("--type", required=True, help="bug or feature")
    parser.add_argument("--title", required=True)
    parser.add_argument("--body", help="the details")

    parser = add_action(actions, common, "update", "edit or triage a submission", update)
    parser.add_argument("id", type=int)
    parser.add_argument("--type", help="bug or feature")
    parser.add_argument("--title")
    parser.add_argument("--body")
    parser.add_argument("--status", help="triage status, e.g. promoted or declined")
    link = parser.add_mutually_exclusive_group()
    link.add_argument("--story-id", type=int, help="link the user story (id) that covers this request")
    link.add_argument("--unlink-story", action="store_true", help="remove the story link")

    parser = add_action(actions, common, "delete", "delete a submission", delete)
    parser.add_argument("id", type=int)

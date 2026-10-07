"""`hub submissions ...`: requests (bugs and features) filed against a project.

Triage has its own commands, because the status follows the covering story:
`attach` promotes, `detach` returns the request to `new`, and `decline` /
`reopen` only work on a request without a story."""

from . import add_action, add_resource, body_from

FIELDS = {"type": "type", "title": "title", "body": "body"}


def list_(client, args):
    filters = {"status": args.status, "type": args.type, "q": args.search}
    query = {key: value for key, value in filters.items() if value}
    return client.request("GET", client.project_path("submissions"), query=query)


def show(client, args):
    return client.request("GET", client.project_path("submissions", args.id))


def create(client, args):
    return client.request("POST", client.project_path("submissions"), body=body_from(args, FIELDS))


def update(client, args):
    return client.request("PATCH", client.project_path("submissions", args.id), body=body_from(args, FIELDS))


def attach(client, args):
    path = client.project_path("submissions", args.id, "story")
    return client.request("PUT", path, body={"user_story_id": args.story_id})


def detach(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id, "story"))


def decline(client, args):
    body = {"reason": args.reason} if args.reason else None
    return client.request("POST", client.project_path("submissions", args.id, "decline"), body=body)


def reopen(client, args):
    return client.request("POST", client.project_path("submissions", args.id, "reopen"))


def delete(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id))


def register(resources, common):
    actions = add_resource(resources, "submissions", "requests filed against the project")

    parser = add_action(actions, common, "list", "list the project's submissions", list_)
    parser.add_argument("--status", help="new, promoted, done, declined, or active (new and promoted)")
    parser.add_argument("--type", help="bug or feature")
    parser.add_argument("--search", help="text to find in the title or body")

    parser = add_action(actions, common, "show", "show one submission", show)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "create", "file a bug or feature request", create)
    parser.add_argument("--type", required=True, help="bug or feature")
    parser.add_argument("--title", required=True)
    parser.add_argument("--body", help="the details")

    parser = add_action(actions, common, "update", "edit a submission's content", update)
    parser.add_argument("id", type=int)
    parser.add_argument("--type", help="bug or feature")
    parser.add_argument("--title")
    parser.add_argument("--body")

    parser = add_action(actions, common, "attach", "attach the covering story; promotes the request", attach)
    parser.add_argument("id", type=int)
    parser.add_argument("--story-id", type=int, required=True, help="the user story's numeric id")

    parser = add_action(actions, common, "detach", "remove the covering story; the request goes back to new", detach)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "decline", "decline a request that has no story", decline)
    parser.add_argument("id", type=int)
    parser.add_argument("--reason", help="why, shown to the requester")

    parser = add_action(actions, common, "reopen", "set a declined request back to new", reopen)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "delete", "delete a submission", delete)
    parser.add_argument("id", type=int)

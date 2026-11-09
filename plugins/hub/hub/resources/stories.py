"""`hub stories ...`: the project's user stories, addressed by slug."""

from . import add_action, add_resource, body_from

FIELDS = {
    "title": "title",
    "description": "description",
    "status": "status",
}


def criteria(args, body):
    """The acceptance criteria replace the whole list; `--no-criteria` clears it."""
    if args.no_criteria:
        body["acceptance_criteria"] = []
    elif args.criterion:
        body["acceptance_criteria"] = args.criterion
    return body


def list_(client, args):
    filters = {"status": args.status, "q": args.search}
    query = {key: value for key, value in filters.items() if value}
    return client.request("GET", client.project_path("stories"), query=query)


def show(client, args):
    return client.request("GET", client.project_path("stories", args.slug))


def create(client, args):
    body = criteria(args, body_from(args, dict(slug="slug", **FIELDS)))
    return client.request("POST", client.project_path("stories"), body=body)


def update(client, args):
    body = criteria(args, body_from(args, dict(new_slug="slug", **FIELDS)))
    if args.reopen:
        body["reopen"] = True
    return client.request("PATCH", client.project_path("stories", args.slug), body=body)


def delete(client, args):
    return client.request("DELETE", client.project_path("stories", args.slug))


def comments(client, args):
    return client.request("GET", client.project_path("stories", args.slug, "comments"))


def comment(client, args):
    return client.request("POST", client.project_path("stories", args.slug, "comments"), body={"body": args.body})


def add_fields(parser):
    parser.add_argument("--description")
    items = parser.add_mutually_exclusive_group()
    items.add_argument("--criterion", action="append", metavar="TEXT",
                       help="an acceptance criterion, in order (repeatable; replaces the list)")
    items.add_argument("--no-criteria", action="store_true", help="clear the acceptance criteria")
    parser.add_argument("--status")


def register(resources, common):
    actions = add_resource(resources, "stories", "the project's user stories")

    parser = add_action(actions, common, "list", "list the project's stories", list_)
    parser.add_argument("--status", help="backlog, shaping, ready, in_sprint, done, archived, or active (not done or archived)")
    parser.add_argument("--search", help="text to find in the title, slug or description")

    parser = add_action(actions, common, "show", "show one story", show)
    parser.add_argument("slug")

    parser = add_action(actions, common, "create", "create a story", create)
    parser.add_argument("--slug", required=True)
    parser.add_argument("--title", required=True)
    add_fields(parser)

    parser = add_action(actions, common, "update", "edit a story or change its status", update)
    parser.add_argument("slug")
    parser.add_argument("--new-slug", help="rename the story's slug")
    parser.add_argument("--title")
    add_fields(parser)
    parser.add_argument("--reopen", action="store_true", help="reopen a done story")

    parser = add_action(actions, common, "delete", "delete a story", delete)
    parser.add_argument("slug")

    parser = add_action(actions, common, "comments", "read a story's comments, newest first", comments)
    parser.add_argument("slug")

    parser = add_action(actions, common, "comment", "add a comment to a story", comment)
    parser.add_argument("slug")
    parser.add_argument("--body", required=True)

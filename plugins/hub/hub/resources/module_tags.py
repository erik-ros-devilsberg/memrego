"""`hub module-tags ...`: the project's module tags, the names a work package
can carry so agents working in parallel see who works where."""

from . import add_action, add_resource


def list_(client, args):
    return client.request("GET", client.project_path("module-tags"))


def set_(client, args):
    return client.request("PUT", client.project_path("module-tags"), body={"items": [] if args.none else args.tag})


def register(resources, common):
    actions = add_resource(resources, "module-tags", "the project's module tags")

    add_action(actions, common, "list", "list the project's module tags", list_)

    parser = add_action(actions, common, "set", "replace the project's module tags (product owner)", set_)
    tags = parser.add_mutually_exclusive_group(required=True)
    tags.add_argument("--tag", action="append", metavar="NAME", help="a module tag, in order (repeatable)")
    tags.add_argument("--none", action="store_true", help="clear the module tags")

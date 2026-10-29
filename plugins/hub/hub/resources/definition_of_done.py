"""`hub definition-of-done ...`: the project's Definition of Done, the checklist
every story must meet before the product owner accepts it. The whole team owns it."""

from . import add_action, add_resource


def list_(client, args):
    return client.request("GET", client.project_path("definition-of-done"))


def set_(client, args):
    return client.request("PUT", client.project_path("definition-of-done"), body={"items": [] if args.none else args.item})


def register(resources, common):
    actions = add_resource(resources, "definition-of-done", "the project's Definition of Done")

    add_action(actions, common, "list", "list the Definition of Done", list_)

    parser = add_action(actions, common, "set", "replace the Definition of Done (product owner or developer)", set_)
    items = parser.add_mutually_exclusive_group(required=True)
    items.add_argument("--item", action="append", metavar="TEXT", help="an item, in order (repeatable)")
    items.add_argument("--none", action="store_true", help="clear the Definition of Done")

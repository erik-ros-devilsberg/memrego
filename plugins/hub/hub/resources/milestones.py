"""`hub milestones ...`: a roadmap's milestones. Added and ordered under their
roadmap, edited (marked reached too) and deleted by their own id. Whoever may
edit the roadmap may write them."""

from . import add_action, add_resource, body_from


def fields(args):
    body = body_from(args, {"title": "title", "description": "description", "target_date": "target_date"})
    if getattr(args, "no_description", False):
        body["description"] = None
    if getattr(args, "no_target_date", False):
        body["target_date"] = None
    if getattr(args, "reached", None) is not None:
        body["reached"] = args.reached
    return body


def add(client, args):
    return client.request("POST", client.project_path("roadmaps", args.roadmap, "milestones"), body=fields(args))


def update(client, args):
    return client.request("PATCH", client.project_path("milestones", args.id), body=fields(args))


def order(client, args):
    return client.request("PUT", client.project_path("roadmaps", args.roadmap, "milestones", "order"), body={"ids": args.id})


def delete(client, args):
    return client.request("DELETE", client.project_path("milestones", args.id))


def register(resources, common):
    actions = add_resource(resources, "milestones", "a roadmap's milestones")

    parser = add_action(actions, common, "add", "add a milestone at the end of a roadmap", add)
    parser.add_argument("roadmap", type=int, help="roadmap id")
    parser.add_argument("--title", required=True)
    parser.add_argument("--description", help="markdown")
    parser.add_argument("--target-date", metavar="YYYY-MM-DD")

    parser = add_action(actions, common, "update", "edit a milestone", update)
    parser.add_argument("id", type=int)
    parser.add_argument("--title")
    description = parser.add_mutually_exclusive_group()
    description.add_argument("--description", help="markdown")
    description.add_argument("--no-description", action="store_true", help="clear the description")
    target = parser.add_mutually_exclusive_group()
    target.add_argument("--target-date", metavar="YYYY-MM-DD")
    target.add_argument("--no-target-date", action="store_true", help="clear the target date")
    reached = parser.add_mutually_exclusive_group()
    reached.add_argument("--reached", action="store_const", const=True, dest="reached",
                         help="mark it reached: it leaves the overview")
    reached.add_argument("--not-reached", action="store_const", const=False, dest="reached",
                         help="take the reached mark off")

    parser = add_action(actions, common, "order", "reorder a roadmap's milestones", order)
    parser.add_argument("roadmap", type=int, help="roadmap id")
    parser.add_argument("--id", action="append", type=int, required=True, metavar="MILESTONE",
                        help="every milestone of the roadmap, each once, in the new order (repeatable)")

    parser = add_action(actions, common, "delete", "delete a milestone", delete)
    parser.add_argument("id", type=int)

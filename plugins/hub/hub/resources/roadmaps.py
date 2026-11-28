"""`hub roadmaps ...`: the project's roadmaps, each with its milestones, addressed
by id. Choosing the project's roadmap stays in the dashboard."""

from . import add_action, add_resource, body_from


def text_fields(args):
    body = body_from(args, {"name": "name", "description": "description"})
    if getattr(args, "no_description", False):
        body["description"] = None
    return body


def list_(client, args):
    return client.request("GET", client.project_path("roadmaps"))


def show(client, args):
    return client.request("GET", client.project_path("roadmaps", args.id))


def create(client, args):
    return client.request("POST", client.project_path("roadmaps"), body=text_fields(args))


def update(client, args):
    return client.request("PATCH", client.project_path("roadmaps", args.id), body=text_fields(args))


def delete(client, args):
    return client.request("DELETE", client.project_path("roadmaps", args.id))


def register(resources, common):
    actions = add_resource(resources, "roadmaps", "the project's roadmaps and their milestones")

    add_action(actions, common, "list", "list the roadmaps with their milestones, the chosen one first", list_)

    parser = add_action(actions, common, "show", "show one roadmap with its milestones", show)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "create", "create a roadmap (product owner or developer)", create)
    parser.add_argument("--name", required=True)
    parser.add_argument("--description", help="markdown")

    parser = add_action(actions, common, "update", "edit a roadmap (product owner or developer)", update)
    parser.add_argument("id", type=int)
    parser.add_argument("--name")
    description = parser.add_mutually_exclusive_group()
    description.add_argument("--description", help="markdown")
    description.add_argument("--no-description", action="store_true", help="clear the description")

    parser = add_action(actions, common, "delete", "delete a roadmap and its milestones (product owner or developer)", delete)
    parser.add_argument("id", type=int)

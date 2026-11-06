"""`hub repositories ...`: the project's repositories, one of which a work package
names. Writing them is for the dashboard."""

from . import add_action, add_resource


def list_(client, args):
    return client.request("GET", client.project_path("repositories"))


def register(resources, common):
    actions = add_resource(resources, "repositories", "the project's repositories")

    add_action(actions, common, "list", "list the project's repositories", list_)

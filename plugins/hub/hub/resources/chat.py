"""`hub chat ...`: the project's one chat, shared by its members and their
agents. Each turn: read what anyone but you posted since your last read, do the
work, post the progress. Questions about the work go to story or work package
comments."""

from . import add_action, add_resource


def read(client, args):
    query = {"all": 1} if args.all else None
    return client.request("GET", client.project_path("chat"), query=query)


def post(client, args):
    return client.request("POST", client.project_path("chat"), body={"body": args.body})


def register(resources, common):
    actions = add_resource(resources, "chat", "the project's chat, shared by the team and its agents")

    parser = add_action(actions, common, "read", "what anyone but you posted since your last read (now read)", read)
    parser.add_argument("--all", action="store_true", help="the whole chat, oldest first, yours included")

    parser = add_action(actions, common, "post", "post your progress to the project's chat", post)
    parser.add_argument("--body", required=True)

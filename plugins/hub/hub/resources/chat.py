"""`hub chat ...`: the turn-based chat with the token's human in the project.
Each turn: read what the human wrote since the last turn, do the work, post the
progress. Questions about the work go to story or work package comments."""

from . import add_action, add_resource


def read(client, args):
    query = {"all": 1} if args.all else None
    return client.request("GET", client.project_path("chat"), query=query)


def post(client, args):
    return client.request("POST", client.project_path("chat"), body={"body": args.body})


def register(resources, common):
    actions = add_resource(resources, "chat", "the turn-based chat with your human")

    parser = add_action(actions, common, "read", "what your human wrote since your last turn (now read)", read)
    parser.add_argument("--all", action="store_true", help="the whole chat, oldest first")

    parser = add_action(actions, common, "post", "post your progress to your human", post)
    parser.add_argument("--body", required=True)

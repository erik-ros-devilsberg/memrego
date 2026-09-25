"""`hub whoami`: who the token acts as, and which projects it reaches."""


def run(client, args):
    return client.request("GET", "/whoami")


def register(resources, common):
    parser = resources.add_parser(
        "whoami",
        parents=[common],
        help="show the token's owner and project scope",
        description="Show the human the token acts as and its project scope (abilities).",
    )
    parser.set_defaults(run=run)

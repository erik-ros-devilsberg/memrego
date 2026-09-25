"""One module per API resource. Each exposes `register(subparsers, common)`,
which adds its actions and sets `run(client, args)` on each of them."""


def body_from(args, fields):
    """Build a request body from the options that were given.

    `fields` maps option dest -> API field. Options left out are not sent, so an
    update only touches what the agent named.
    """
    return {api: getattr(args, dest) for dest, api in fields.items() if getattr(args, dest, None) is not None}


def add_action(actions, common, name, help_text, run):
    """Add one action parser that inherits --project and runs `run`."""
    parser = actions.add_parser(name, parents=[common], help=help_text, description=help_text)
    parser.set_defaults(run=run)
    return parser


def add_resource(resources, name, help_text):
    """Add a resource parser and return the subparsers for its actions."""
    parser = resources.add_parser(name, help=help_text, description=help_text)
    actions = parser.add_subparsers(dest="action", metavar="<action>", parser_class=type(parser))
    actions.required = True
    return actions

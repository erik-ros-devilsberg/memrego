"""`hub sprints ...`: the project's sprints, addressed by slug. Approval and
closing are human-only, so there is no approve or close command. Approving
starts a sprint, so the API refuses to move a proposed (or cancelled, or done)
sprint to `in_progress` or `review`, and refuses `--status done`. An agent that
finished a sprint sets `--status review`, unless its token has `human_sends_to_review`
on (see `whoami`): then a human does, and the API refuses the agent's move into or out
of review. A sprint has no criteria of its own: `sprints show` returns the project's
Definition of Done instead. A story is in one sprint at most: `--move` confirms taking
stories out of the proposed sprint they are in. `--status cancelled` is refused while
the sprint still has stories: send each back to the backlog or archive it first."""

from . import add_action, add_resource, body_from

FIELDS = {"name": "name", "goal": "goal", "start": "start_date", "end": "end_date", "risks": "risks", "status": "status", "stories": "stories"}


def body(args, slug_dest):
    sent = body_from(args, dict({slug_dest: "slug"}, **FIELDS))
    if args.move:
        sent["move"] = True
    return sent


def list_(client, args):
    return client.request("GET", client.project_path("sprints"))


def show(client, args):
    return client.request("GET", client.project_path("sprints", args.slug))


def create(client, args):
    return client.request("POST", client.project_path("sprints"), body=body(args, "slug"))


def update(client, args):
    return client.request("PATCH", client.project_path("sprints", args.slug), body=body(args, "new_slug"))


def delete(client, args):
    return client.request("DELETE", client.project_path("sprints", args.slug))


def add_fields(parser):
    parser.add_argument("--goal", help="fixed once the sprint is approved")
    parser.add_argument("--start", metavar="YYYY-MM-DD", help="first day of the sprint (required on create; fixed once approved)")
    parser.add_argument("--end", metavar="YYYY-MM-DD", help="last day of the sprint (required on create; fixed once approved)")
    parser.add_argument("--risks")
    parser.add_argument("--status", help="review when finished (unless whoami lists the project in human_sends_to_review_on), in_progress to go back to work; approving starts a sprint and closing ends it (both human-only)")
    parser.add_argument("--story", dest="stories", action="append", metavar="SLUG",
                        help="a story in this sprint; repeat for more (replaces the list)")
    parser.add_argument("--move", action="store_true",
                        help="take the stories out of the proposed sprint they are in (refused without it); "
                             "a story in a running sprint never moves")


def comments(client, args):
    return client.request("GET", client.project_path("sprints", args.slug, "comments"))


def comment(client, args):
    return client.request("POST", client.project_path("sprints", args.slug, "comments"), body={"body": args.body})


def register(resources, common):
    actions = add_resource(resources, "sprints", "the project's sprints")

    add_action(actions, common, "list", "list the project's sprints", list_)

    parser = add_action(actions, common, "show", "show one sprint", show)
    parser.add_argument("slug")

    parser = add_action(actions, common, "create", "create a sprint", create)
    parser.add_argument("--slug", required=True)
    parser.add_argument("--name", required=True)
    add_fields(parser)

    parser = add_action(actions, common, "update", "edit a sprint or change its status", update)
    parser.add_argument("slug")
    parser.add_argument("--new-slug", help="rename the sprint's slug")
    parser.add_argument("--name")
    add_fields(parser)

    parser = add_action(actions, common, "delete", "delete a sprint", delete)
    parser.add_argument("slug")

    parser = add_action(actions, common, "comments", "read a sprint's comments, newest first", comments)
    parser.add_argument("slug")

    parser = add_action(actions, common, "comment", "add a comment to a sprint", comment)
    parser.add_argument("slug")
    parser.add_argument("--body", required=True)

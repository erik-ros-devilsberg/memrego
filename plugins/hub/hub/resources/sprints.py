"""`hub sprints ...`: the project's sprints, addressed by slug. Approval and
closing are human-only, so there is no approve or close command and the API
rejects `--status approved` and `--status done`. An agent that finished a sprint
sets `--status review`."""

import argparse

from . import add_action, add_resource, body_from

FIELDS = {"name": "name", "goal": "goal", "start": "start_date", "end": "end_date", "risks": "risks", "status": "status", "stories": "stories"}


class Criterion(argparse.Action):
    """`--criterion` and `--done-criterion` append to one list, so the
    acceptance criteria keep the order they were given in."""

    def __call__(self, parser, namespace, value, option_string=None):
        criteria = getattr(namespace, self.dest) or []
        criteria.append({"text": value, "done": option_string == "--done-criterion"})
        setattr(namespace, self.dest, criteria)


def body(args, slug_dest):
    data = body_from(args, dict({slug_dest: "slug"}, **FIELDS))
    if args.criteria is not None:
        data["acceptance_criteria"] = args.criteria
    return data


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
    parser.add_argument("--goal")
    parser.add_argument("--start", metavar="YYYY-MM-DD", help="first day of the sprint (required on create)")
    parser.add_argument("--end", metavar="YYYY-MM-DD", help="last day of the sprint (required on create)")
    parser.add_argument("--risks")
    parser.add_argument("--status", help="e.g. in_progress, or review when finished; not approved or done (human-only)")
    parser.add_argument("--criterion", dest="criteria", action=Criterion, metavar="TEXT",
                        help="an open acceptance criterion; repeat for more (replaces the list)")
    parser.add_argument("--done-criterion", dest="criteria", action=Criterion, metavar="TEXT",
                        help="a met acceptance criterion; mix freely with --criterion")
    parser.add_argument("--story", dest="stories", action="append", metavar="SLUG",
                        help="a story in this sprint; repeat for more (replaces the list)")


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

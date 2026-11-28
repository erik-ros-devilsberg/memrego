"""Entry point: parse the command line, run one command, print the result.

`hub <resource> <action> [options]`. Each resource module registers its own
actions; this file only wires them together and owns the output contract:
JSON on stdout and exit 0 on success, one message on stderr and a distinct
exit code on failure (see core.py).
"""

import argparse
import json
import os
import sys

from . import core
from .resources import (chat, definition_of_done, milestones, module_tags, repositories, roadmaps, sprints, stories,
                        submissions, whoami, work_packages)

RESOURCES = (whoami, submissions, stories, sprints, work_packages, chat, module_tags, repositories, definition_of_done,
             roadmaps, milestones)


class ArgumentError(Exception):
    """argparse wants to exit; we report and return a code instead."""


class Parser(argparse.ArgumentParser):
    def error(self, message):
        raise ArgumentError(f"{self.prog}: {message}")


def build_parser():
    parser = Parser(prog="hub", description="Memrego agent API client.")
    # Every command accepts --project, placed after the action like any option.
    common = Parser(add_help=False)
    common.add_argument("--project", help="project slug (default: AGILE_AGENTIC_PROJECT)")

    resources = parser.add_subparsers(dest="resource", metavar="<resource>", parser_class=Parser)
    resources.required = True
    for module in RESOURCES:
        module.register(resources, common)
    return parser


def main(argv=None, environ=None, cwd=None, opener=None, stdout=None, stderr=None):
    argv = sys.argv[1:] if argv is None else argv
    environ = os.environ if environ is None else environ
    stdout = stdout or sys.stdout
    stderr = stderr or sys.stderr
    config = None
    client = None

    def scrub(text):
        # Belt and braces: whatever the API or a network error echoes back,
        # the token never leaves this process.
        token = config.token if config else None
        return text.replace(token, "***") if token else text

    def warn_if_outdated():
        # The server names the plugin version it ships: an older CLI says so,
        # success or failure, and the command still ran.
        warning = core.version_warning(client.server_version if client else None)
        if warning:
            stderr.write(warning + "\n")

    try:
        args = build_parser().parse_args(argv)
        config = core.Config(environ, cwd or os.getcwd(), getattr(args, "project", None))
        client = core.Client(config, opener)
        result = args.run(client, args)
    except SystemExit as exit_:
        # --help prints and exits 0 through argparse.
        return exit_.code or 0
    except ArgumentError as error:
        stderr.write(str(error) + "\n")
        return core.EXIT_GENERIC
    except core.HubError as error:
        stderr.write(scrub(str(error)) + "\n")
        warn_if_outdated()
        return error.exit_code

    if result is not None:
        stdout.write(scrub(json.dumps(result, indent=2, ensure_ascii=False)) + "\n")
    warn_if_outdated()
    return 0


if __name__ == "__main__":
    sys.exit(main())

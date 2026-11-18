"""`hub submissions ...`: requests (bugs and features) filed against a project.

Triage has its own commands, because the status follows the covering story:
`attach` promotes and `detach` returns the request to `new`. `decline`,
`reopen` and `done` set the status by hand, with or without a story; an
attached story stays, and its next status change sets the status again. `images add` and `images
remove` manage a request's images; `show` lists them, and `images get` saves
one to a file (the image endpoint needs the token)."""

from . import add_action, add_resource, body_from

FIELDS = {"type": "type", "title": "title", "body": "body"}


def list_(client, args):
    filters = {"status": args.status, "type": args.type, "q": args.search}
    query = {key: value for key, value in filters.items() if value}
    return client.request("GET", client.project_path("submissions"), query=query)


def show(client, args):
    return client.request("GET", client.project_path("submissions", args.id))


def create(client, args):
    return client.request("POST", client.project_path("submissions"), body=body_from(args, FIELDS))


def update(client, args):
    return client.request("PATCH", client.project_path("submissions", args.id), body=body_from(args, FIELDS))


def attach(client, args):
    path = client.project_path("submissions", args.id, "story")
    return client.request("PUT", path, body={"user_story_id": args.story_id})


def detach(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id, "story"))


def decline(client, args):
    body = {"reason": args.reason} if args.reason else None
    return client.request("POST", client.project_path("submissions", args.id, "decline"), body=body)


def reopen(client, args):
    return client.request("POST", client.project_path("submissions", args.id, "reopen"))


def done(client, args):
    return client.request("POST", client.project_path("submissions", args.id, "done"))


def comments(client, args):
    return client.request("GET", client.project_path("submissions", args.id, "comments"))


def delete(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id))


def add_image(client, args):
    path = client.project_path("submissions", args.id, "images")
    return client.request("POST", path, file=("image", args.file))


def get_image(client, args):
    return client.download(client.project_path("submissions", args.id, "images", args.image_id), args.file)


def remove_image(client, args):
    return client.request("DELETE", client.project_path("submissions", args.id, "images", args.image_id))


def register(resources, common):
    actions = add_resource(resources, "submissions", "requests filed against the project")

    parser = add_action(actions, common, "list", "list the project's submissions", list_)
    parser.add_argument("--status", help="new, promoted, done, declined, or active (new and promoted)")
    parser.add_argument("--type", help="bug or feature")
    parser.add_argument("--search", help="text to find in the title or body")

    parser = add_action(actions, common, "show", "show one submission", show)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "create", "file a bug or feature request", create)
    parser.add_argument("--type", required=True, help="bug or feature")
    parser.add_argument("--title", required=True)
    parser.add_argument("--body", help="the details")

    parser = add_action(actions, common, "update", "edit a submission's content", update)
    parser.add_argument("id", type=int)
    parser.add_argument("--type", help="bug or feature")
    parser.add_argument("--title")
    parser.add_argument("--body")

    parser = add_action(actions, common, "attach", "attach the covering story; promotes the request", attach)
    parser.add_argument("id", type=int)
    parser.add_argument("--story-id", type=int, required=True, help="the user story's numeric id")

    parser = add_action(actions, common, "detach", "remove the covering story; the request goes back to new", detach)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "decline", "decline a request; an attached story stays", decline)
    parser.add_argument("id", type=int)
    parser.add_argument("--reason", help="why, shown to the requester")

    parser = add_action(actions, common, "reopen", "set a request back to new; an attached story stays", reopen)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "done", "mark a request done by hand; an attached story stays", done)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "comments", "read a request's comments, newest first", comments)
    parser.add_argument("id", type=int)

    parser = add_action(actions, common, "delete", "delete a submission", delete)
    parser.add_argument("id", type=int)

    images = add_resource(actions, "images", "a submission's images")

    parser = add_action(images, common, "add", "upload an image (JPEG, PNG, GIF or WebP, at most 3 MB)", add_image)
    parser.add_argument("id", type=int)
    parser.add_argument("file", help="path to the image")

    parser = add_action(images, common, "get", "save an image to a file", get_image)
    parser.add_argument("id", type=int)
    parser.add_argument("image_id", type=int, help="the image's id, from `submissions show`")
    parser.add_argument("file", help="where to save it")

    parser = add_action(images, common, "remove", "remove an image", remove_image)
    parser.add_argument("id", type=int)
    parser.add_argument("image_id", type=int, help="the image's id, from `submissions show`")

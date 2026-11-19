<?php

namespace App\Support;

/**
 * The one format for project, story and sprint slugs: lower-case letters and
 * digits in words joined by single hyphens. A slug ends up in URLs, so nothing
 * that a URL treats specially (dots, slashes, percent signs) can get in.
 */
final class Slug
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const RULE = 'regex:'.self::PATTERN;
}

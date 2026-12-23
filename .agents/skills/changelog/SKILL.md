---
name: changelog
description: >-
  Create a changelog for a tine version (a git tag, e.g. a release tag like 2026.11.5, a monthly
  tag like main-2026.02.15-2 or a weekly tag) with scripts/git/changelog.sh, plus a short summary of the most
  important new features and bugfixes. Use when the user asks for a changelog of a version ("create a changelog
  for <version>", "what changed between <tag1> and <tag2>") or names a version with a reference version.
license: AGPL-3.0
metadata:
  author: Philipp Schüle with OpenCode / Qwen 3.8
  version: "1.0"
---

# Changelog of a version

A changelog for a version tag against a reference (previous) tag: the output of `scripts/git/changelog.sh` plus a
short summary of the most important new features and bugfixes. The result is a markdown file in the workspace, not
a commit to the repository.

## Input

- **Version**: the git tag of the new version, e.g. `main-2026.12.23-5`. Ask if not given.
- **Reference version**: the git tag of the previous version, e.g. `main-2026.12.17-1`. If not given,
  find the previous tag of the same line (below).

Tag naming (docs/operators/Releases.md): customer `<branch with / replaced by ->-<date>-<counter>`
(e.g. `main-2026.12.23-5`), monthly `main-<date>-<counter>`, weekly `weekly-<year>.<week>.<counter>`,
beta `<tine version>-<date>-<counter>`, LTS `<tine version>.<counter>`. Older tags have a dot or nothing in front
of the counter (`main-2026.02.15.2`).

## 1. Check the tags

```bash
cd /tine20
git tag -l <version>
git tag -l <reference>
```

A tag that is missing → `git fetch --tags` (devctl `fetch` in the AI coding setup) and check again; still missing
→ stop and tell the user.

Previous tag of the same line (if the reference version is not given): list the tags of the line, sort them
version-wise and take the one directly before the version:

```bash
git tag -l 'main-2026.12*' | sort -V   # the line = the tag without the last -<counter>
```

Confirm the found reference version with the user before generating.

## 2. Generate the changelog

```bash
cd /tine20
bash scripts/git/changelog.sh <reference> <version>
```

- Argument order: reference version first, version second. Always pass both - the script asks interactively for
  missing ones.
- Without `--full` the script prints `### Features`, `### Bugfixes`, `### Tweaks`; with `--full` additionally
  `### Other Changes`, `### CI Changes`, `### Refactoring`. Add `--full` only if the user asks for it.
- The script only matches conventional commit subjects (`feature(App): ...`, `fix(App): ...`,
  `tweak(App): ...`) and leaves out ci, fixup, WIP, Draft and merge commits; without `--full` everything else
  is not shown at all.

## 3. Write the changelog file

Save it to `/workspace/gitlab-files/changelog-<version>.md` (workspace artifact - never commit it to the
repository). Layout:

```markdown
# Changelog <version>

| | |
|---|---|
| Version | `<version>` |
| Reference version | `<reference>` |
| Date | <date of the tag, e.g. 2026-12-23> |
| Generated with | `scripts/git/changelog.sh <reference> <version>` (plus ` --full` if it was used) |

## Summary

### Most important new features

- **<App>**: <user-facing wording>

### Most important bugfixes

- **<App>**: <user-facing wording>

## Changelog

<the output of the script, unchanged>
```

## Summary

Pick the 5-10 most important changes per category:

- **Features**: new capabilities users can see - new protocol versions, new apps / areas, security features,
  new ways of working (e.g. "EventManager on Forms"). Group related commits of one app into one bullet.
- **Bugfixes**: what users notice - mail, calendar, sync, login, data loss, performance, security, out of
  memory. Group related commits (e.g. all grant / ACL fixes) into one bullet.
- Leave out: CI, tests, e2e tests, refactoring, translations, dependency bumps, documentation.
- User-facing wording, the app name in bold first, no commit hashes.

## Report

Tell the user the path of the changelog file and the summary (it is already in the file). If the user wants the
changelog somewhere else (e.g. as a gitlab comment or a mail text), adapt it from the file.

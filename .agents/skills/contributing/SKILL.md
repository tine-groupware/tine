---
name: contributing
description: >-
  How a change gets into tine: target branch (features: main, fixes: oldest supported major, merged forward), own
  topic branch, test first (TDD - also in plans / plan mode), which tests to run locally, commit, merge request
  description, new e2e tests (merged only after 2 passing pipelines in a row), and what to do when the pipeline of a
  merge request failed (rebase first, random fails are fixed).
  Use when planning or starting a bug fix / feature, before committing, when creating a merge request, when a merge
  request adds an e2e test, or when a pipeline failed.
license: AGPL-3.0
metadata:
  author: Cornelius Weiss with Claude Code
  version: "1.7"
---

# Contributing a change

Tool independent - how to run tests, push or open a merge request depends on the dev setup (e.g. tine-dev
`console`, or the tools of an AI coding setup). Conventions for commit messages: AGENTS.md, "Contributing
expectations". Reviews: skill `review`.

## Target branch

* The supported major branches and their roles are the CI variables of the gitlab project (job `merge` in
  `ci/gitlab-ci/merge_jobs.yml`); older branches are out of support:
  * `TINE_VERSION_NEXT` = `main`: the development branch.
  * `TINE_VERSION_BETA` (only between the feature freeze and the release of the next major version): its beta.
  * `TINE_VERSION_BE`: the current release, e.g. `2026.11` - stable.
  * `TINE_VERSION_LTS`: the release before, e.g. `2025.11` - stable, long term support.

  The values: the log of the latest job `merge` names the steps (`*** merge 2025.11 -> 2026.11`, `*** merge
  2026.11 -> main`; one more step: a beta). A major branch with release tags (`git tag -l '2026.11.*'`, e.g.
  `2026.11.2`) is released.
* **Features, tweaks and refactorings target `main`.** The released branches, and a beta, are stable: they get
  bug fixes and security fixes - and the completion of a feature of their release that isn't finished yet (a
  missing part of it, not something new on top of it). Judge it from the history of the feature (which branches
  have it, since when, its merge requests) and the request; ask the user if in doubt, and say in the merge request
  why it targets a stable branch. Also ask in other borderline cases (a fix that changes the behaviour, a small
  tweak users of the stable version need).
* **Fixes target the oldest supported major branch that has the bug** (e.g. `2025.11`). Find out which branches
  have it - code may exist only on newer branches, e.g. `git log origin/2026.11..origin/main -S<symbol>`. Major
  branches are merged forward into the newer ones (`2025.11` → `2026.11` → `main`), so the fix reaches them
  without cherry-picks. Never target a newer branch to "save" the merge.
* The LTS branch gets only fixes with a low risk to break something. A fix with a higher risk targets
  `TINE_VERSION_BE` (or `main`, if it is too risky for a stable branch), e.g. a change in shared code that many apps
  use (export engine, Tinebase base classes, ExtJS library) or a fix of a misconfiguration / bad template rather
  than of a bug of tine. Say in the merge request why it doesn't target the oldest branch with the bug. Ask the
  user if unclear.
* Work on an own topic branch on top of it (`pu/<you>/<topic>`), never directly on a major branch or on someone
  else's branch. For a fix on top of someone else's merge request: an own branch on top of theirs, merge request
  into their branch.
* Changes under `.agents/` (these skills) - new, changed and deleted files: in the LTS branch
  (`TINE_VERSION_LTS`), merged forward. The CI job `prevent_dot_agents_changes` fails merge requests into newer major
  branches that change `.agents`; if a change is needed only there, set the label
  `allow-failure-prevent-dot-agents-changes` and say why in the description.

## Test first (TDD)

Bug fixes and features start with the test, the code comes after it - also in a plan (plan mode, a plan agent): a
plan of a change starts with its test, not with the code.

1. **Red:** write the test that shows the bug or describes the new behaviour, where the repo has tests for it
   (PHPUnit for PHP, Jest for JS logic, e2e for a UI flow). Run it and check that it fails - for the expected reason,
   not because of a typo, a missing fixture or the setup.
2. **Green:** make the change, as small as it can be. Run the test again: it passes. Then the tests of the code you
   changed directly (see "Which tests to run locally").
3. **Refactor** if needed, with the tests green.

* A plan names the test(s) written first - file, class / method or test case, what it checks - and the step that
  runs them and sees them fail, before the steps of the implementation.
* A changed behaviour: change the existing test first (it fails), then the code.
* No automated test possible (e.g. a pure layout / css change, the timing of an external service, a template only):
  say so in the plan and in the merge request, with the reason, and reproduce instead (a temporary script, measured
  values or screenshots) - it shows the bug before and its absence after the change.
* The merge request says that the test failed without the change and passes with it.

## Which tests to run locally

The CI runs the full suites on every merge request pipeline. Locally run only what the change needs:

* the new / changed tests (`--filter <testMethod>`), and the tests of the code you changed directly (the test
  methods of the class / feature, an e2e test of the dialog)
* not whole test classes, app suites or all e2e tests for a simple fix / feature - they take minutes, and failures
  that come from the environment (e.g. external services, eDocument validation) cost time without telling anything
  about the change
* broader runs only when the task needs it (changes in shared code like Tinebase, the filesystem, the controller /
  model base classes, update scripts touching many records, a refactoring) or the user asks for it
* a test that fails: check it against the target branch before blaming the change (e.g. `git stash`, run that one
  test, `git stash pop`), and say in the merge request which local failures exist without the change
* add tests for the change where the repo has them (PHPUnit for PHP, e2e / Jest for JS)

## Commit

* Conventional commits (AGENTS.md), the subject says what changed for the user, the body explains the why (cause,
  and which commit introduced it if known).
* Config changes - a new, renamed or removed config option or feature switch (`<App>_Config`, `config.inc.php`),
  a changed default or a changed meaning: administrators need to know them before they update, so mark them for
  the release notes, in the commit that changes the config:
  * `@releasenotes: <option> - <what changed, what the administrator has to do>` in the body of the commit message,
    e.g. `@releasenotes: smtp.additionaldomains is renamed to smtp.additionalexternaldomains - the update moves
    the value of the database, rename it in config.inc.php`
  * an entry in `tine20/RELEASENOTES.md` of the target branch, section
    `# GENERAL CHANGES (Administrative/Operative)`: `## <what changed>` and a line per option
    (`- imap.allowExternalEmail -> smtp.allowAnyExternalDomains`)
* Meaningful commits: one commit per logical change - they are merged as they are (no squash, see "Merge
  request"), so the history of the merge request is the history of the target branch. Several logical changes in
  one merge request stay separate commits, e.g. a feature and a fix found on the way. A change of shared code
  (Tinebase, widgets, base classes) is an own commit with its own scope, also when a feature needs it or showed
  the problem, and also when asked for "in the same change / merge request" - that means the same merge request,
  not the same commit.
* Corrections of an own commit not merged yet (review findings, a forgotten case, a failed test) go into that
  commit: amend, or `git commit --fixup <commit>` + `git rebase -i --autosquash <target branch>` (without an editor:
  `GIT_SEQUENCE_EDITOR=true`), then push with force with lease - no "fix review" commits on top.
* Only when the user asks for it. Never commit secrets, temporary scripts, screenshots or local config.
* The repo is public (GitHub): no internal hostnames / URLs, internal project paths, customer names or customer
  data in code, tests, config defaults, commit messages or skills.

## Merge request

* Title = subject of the (main) commit, target = the target branch, remove the source branch after merge.
* No squash: switch off "Squash commits" (the gitlab project preselects it) - the commits are merged as they are.
* Description in English (not all developers speak German):
  * what was wrong / is new
  * the cause (and which commit introduced it, if known)
  * the fix / the implementation, and decisions made on the way
  * what was tested: reproduced or only derived from the code, before / after
  * what is known but not done (follow-ups, other branches)
* Assign it to the user who asked for it; reviewers only when the user names them.
* Text written by an agent under the user's account: mark it (e.g. "Claude Code, on behalf of <user>").

## New e2e tests: 2 passing pipelines before the merge

A merge request that adds an e2e test (a new file or new test cases in `tests/e2etests`) is merged only after its
pipeline passed **2 times in a row**, including the e2e job (`js-e2e-tests-source`). The same applies to a fix of
a flaky e2e test. One green run doesn't show that a test is stable: flaky tests pass most of the time. Not for
diagnostics only: a merge request that only makes a flaky test report more on a failure (state, logs, requests in
flight) - its steps, waits and checks stay the same - needs one green run like any other; say so in its
description. A change of the steps, waits or checks is a fix (2 runs). The agent that creates or works on the merge
request takes care of it:

* Keep the merge request a draft until the 2 runs passed: don't mark it ready, don't merge it.
* The runs count on the code that is merged. Retries of the e2e job and new pipelines of the same code count; a
  change of the merge request (new commit, amend, rebase) starts the count again.
* After each green run retry the e2e job, or start a new pipeline of the same code (e.g. a push of an amend
  without changes if the tools can't retry jobs), until 2 runs in a row passed.
* A failed run starts the count again. If the new test failed, it is flaky: find the cause and fix it (see "Failed
  pipeline", step 4), then count again.
* A known random fail of another test doesn't start the count again - that run doesn't count either, retry the e2e
  job. Known: a test the merge request doesn't touch failed the same way on other pipelines already (of the target
  branch or of other merge requests), and the new / fixed test passed in that run (summary at the end of the job
  log). Its fix: see "Failed pipeline", step 4 - or the merge request / issue that already works on it. A failure
  of another test not seen elsewhere starts the count again: the new test may cause it (e.g. state left behind -
  test files run in parallel with the same user).
* Write the 2 runs (ids of the pipelines or jobs) into the description of the merge request, section "Tested", and
  the runs skipped for a known random fail with the failed test and its fix. Reviewers merge only with these 2
  runs in the description.

## Failed pipeline

1. **Rebase first:** rebase the branch onto the current target branch and push it (force with lease) - that starts
   a new pipeline. Failures fixed on the target branch meanwhile are gone then. Only own branches; for a merge
   request of someone else tell the user instead. Check that the rebased patch equals the original
   (`diff <(git show <old>) <(git show HEAD)`).
2. **Find the failing test:** the failed jobs of the pipeline, the summary at the end of the job log ("Summary of
   all failing tests" for e2e) or the test report of the pipeline.
3. **Related or random?** A failure in code the merge request doesn't touch, which also fails or passes on other
   pipelines with the same code, is a random fail (flaky test or a race in the code).
4. **Random fails are fixed, not retried:** find the cause - in tests typically fixed sleeps, clicks before a load
   / mask finished, waiting for the wrong thing; or a race in the code. Where the fix goes:
   * **in the same merge request**, as an own commit, if that merge request is meant to be merged soon (not a
     draft) and its target branch is the oldest major branch that has the test;
   * otherwise on an own branch of the oldest major branch that has the test, with its own merge request; mention
     it in the merge request that hit the failure.

   Reproduce the race if possible (e.g. delay the request via puppeteer request interception) and show it fails
   before and passes after. If it can't be reproduced, make the test independent of the suspected timing and let
   it report the actual state on failure (shown items, grid state, ...), so the next failure tells the cause.

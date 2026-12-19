---
name: flag-report
description: |
    Report the Feature flags defined in the code: what each hides, its cleanup issue and
    that issue's state, and how long the flag has existed. Use for /flag-report, or when the
    user asks which flags exist or which are due for retirement.
---

# flag-report

Every Feature flag is temporary ([ADR-0042](../../../docs/adr/0042-releases-versions-and-feature-flags.md)
§10–§12). Each one names a cleanup issue that removes it once it is on for everyone. This
skill lists the flags so old ones get retired instead of piling up. Invoked as `/flag-report`.

It only reads. Never switch a flag, edit an issue or change a label from this skill.

## 1. Find the flags

Each flag is a class in `app/Features/` that extends `App\Support\Flags\Flag`. Measure from
`main`, not from the current branch:

```sh
git fetch origin main
git ls-tree --name-only origin/main app/Features/
```

For each file, read it with `git show origin/main:<path>` and take:

- **Name**: the `$name` property, such as `communications`.
- **Hides**: the class docblock. Shorten it to one plain line naming the screen or feature.
- **Cleanup issue**: the `CLEANUP_ISSUE` constant.

Done when you hold every flag on `main` with those three facts. If a branch adds or removes
a flag, mention it under the table, but leave it out of the rows.

## 2. Work out each flag's age

The date the flag's file first landed on `main`:

```sh
git log origin/main --diff-filter=A --follow --format='%ad %h %s' --date=short -- app/Features/<File>.php | tail -1
```

Age is today's date minus that date, in days. The commit subject names the PR that added the
flag; keep its number.

Done when every flag has an added date, an age and the PR that added it.

## 3. Read each cleanup issue

```sh
gh api repos/roytanaka/dmv-rom-v2/issues/<n> --jq '[.state, .title, (.labels | map(.name) | join(","))] | @tsv'
```

Done when every flag has its issue's state (open or closed) and labels.

## 4. Report

One table, oldest flag first:

| Flag | Hides | Added | Age | Cleanup issue | Status |
| --- | --- | --- | --- | --- | --- |

- **Added**: the date and the PR, such as `2026-12-16 (#1112)`.
- **Cleanup issue**: number, state and any `ready-for-agent` label, such as `#1118 open`.
- **Status**: the first of these that applies:
  1. **Issue closed, flag still in code**: the cleanup issue is closed but the class is
     still on `main`. Something went wrong; say so first.
  2. **No cleanup issue**: `CLEANUP_ISSUE` is null. CI should have caught this.
  3. **Due for retirement**: 28 days old or more.
  4. **OK**: anything else.

Under the table, one line per flag that is due for retirement, naming its cleanup issue as the
next step. ADR-0042 §12 retires a flag once it has been on for everyone through one full
Release; the 28-day line is a nudge to check whether that has happened, not a rule.

If there are no flags, say so in one line.

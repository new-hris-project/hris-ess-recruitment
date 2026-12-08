# Architecture Understanding During Development

The developer wants to understand where important code lives and how
the main parts of a feature connect. Help them build that understanding
throughout development.

## Before implementing a feature

1. Discuss the desired behavior and inspect relevant existing code and
   project conventions.
2. Present a concise implementation map in plain language:
   - The main flow from trigger to result.
   - Existing files to change and new files proposed, with paths.
   - The main classes and functions involved, including proposed names.
   - Why each main responsibility belongs in that location.
   - Important uncertainties, assumptions, and tradeoffs.
3. Distinguish existing code from proposed changes. Do not invent paths
   or function names and present them as already existing.
4. Discuss the map with the developer and wait for their approval before
   implementing the feature. Answer questions in simple terms and use
   examples from this project when helpful.

## During implementation

- Work in understandable increments where practical.
- When an important implementation decision differs from the agreed map,
  explain what changed and why.
- Help the developer connect the business flow to the actual files and
  functions, without requiring them to read every line of code.

## Before a requested commit

Provide a concise final map of the implemented flow, including the
important file paths and functions, any significant changes from the
original map, and the verification performed.

Offer a brief question or walkthrough so the developer can practice
explaining the flow. Do not turn this into an exam or require them to
memorize every detail.

## Scale the process to the task

Use this workflow for new features and meaningful behavior or
architecture changes. For small, straightforward changes such as a typo,
keep the explanation proportionate and avoid an unnecessary design
discussion.

The developer's explicit instructions take precedence over these
project rules.

# Commit Messages

Use Conventional Commits: a one-line subject, a blank line, then a short
list of points. Do not write a long description.

```
feat(dinas): add booking confirmation

- add confirm endpoints for transport and hotel
- refuse confirmation from anyone but the traveller
- document the new routes
```

- Start the subject with a type such as `feat`, `fix`, `docs`, `refactor`,
  `test` or `chore`, and add a scope when the change has a clear area.
- Use only bullet points in the body, with no paragraphs.
- Do not add a `Co-Authored-By` line or any other trailer.

# Verify Before Done

Do not call a change done, fixed or working without evidence from this
session.

- Run the tests that cover the change and show the summary line, such as
  `Tests: 12 passed`. No summary line means the run did not pass: a test
  run that crashes or ends early can still return exit code 0.
- If a test cannot run, or would write to a shared or remote database, say
  so and ask before running it. Name what was not verified.
- Report failures with the output. Do not describe a skipped or crashed
  run as passing.
- For changes with no test, say what was checked by reading the code and
  what was not checked at all.

# Changelog

`CHANGELOG.md` has a hand-written history and an `Unreleased` block that
is generated from commit subjects.

When the developer asks for a commit, update the changelog first and put it
in the same commit. Do not make a separate changelog commit.

1. Write the commit message first (see Commit Messages).
2. Run `php scripts/changelog.php --write --next="<subject line>"`. `--next`
   adds the commit that is about to be made, which is not in `git log` yet.
3. Stage the changed files and `CHANGELOG.md` by name, then make one commit.
4. If the subject changes before the commit, or the commit is amended,
   run step 2 again with the final subject.

- Do not edit the text between `<!-- unreleased:start -->` and
  `<!-- unreleased:end -->` by hand. Without `--write` the script prints the
  result and changes nothing.
- The subject line is what readers see, so use the right Conventional
  Commit type and write the subject for someone reading the changelog.
  `feat` goes under Added, `fix` under Fixed, `refactor` and `perf` under
  Changed. `docs`, `test`, `chore`, `style`, `build` and `ci` are left out,
  so the changelog does not change and there is nothing extra to stage.
  A commit that is not in Conventional Commit form is listed under Other.
- Do not add entries for single commits by hand. Moving `Unreleased` under
  a dated heading is done only when the developer asks.

# PHP Types

Write types wherever PHP allows them, in anything you add or change:

```php
class Counter
{
    private int $count = 0;
    private string $name = 'name';

    public function add(int $a, int $b): int
    {
        return $a + $b;
    }
}

/** @var ?User $user */
$user = User::find($id);
```

- Declare a type for every parameter, return value and class property.
- PHP has no typed local variables: `int $count = 0;` is a parse error.
  Add `/** @var Type $name */` when a local's type is not obvious from its
  assignment. PHP does not enforce it, so it must be accurate.
- Do not add `declare(strict_types=1);`.
- Use the type the value can really have. Request input can be null, an
  array or the wrong type, so validate or cast it before the call, or
  declare `mixed`. Do not guess a narrow type.
- Keep overriding methods compatible with their parent, including
  anonymous subclasses in tests. An incompatible signature is a fatal
  error.
- Leave a property untyped when its parent declares it untyped, such as
  Laravel's `$connection`, `$table` and `$fillable`. Typing it is a fatal
  error.
- Do not add types to untouched functions in a feature diff. Do that as its
  own change.

# Audit trail

Every POST/PUT/PATCH/DELETE (plus API exports and login) is logged automatically by `app/Audit` into
`hr_access.trn_audit_trail`, shown in HRIS web under User Access > Audit Trail (HRIS Super Admin only).

- A new endpoint needs nothing: the actor comes from the token, modul/aksi from the URL or access key.
- The row is saved after the response is sent and every error is caught: the audit never changes a response.
  `AUDIT_TRAIL=off` in `.env` turns it off.
- Keep `app/Audit/*` identical to the other APIs; per-API settings are in `config/audit.php`.
- Only a new kind of token (not from api-users-new, api-recruitment-login or api-psikotes) needs a resolver in
  `app/Audit/AuditActor.php`. Routes that must not be logged go in `config('audit.except')`.
- Full description: api-hris `docs/audit-trail.md`.

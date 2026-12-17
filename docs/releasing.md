# Releasing

The maintainer's checklist. Releases are cut from `main` by pushing a tag; the
[release workflow](../.github/workflows/release.yml) checks the tag, runs the
full CI on the tagged commit and publishes a GitHub Release whose notes are the
matching section of [CHANGELOG.md](../CHANGELOG.md). Packagist reads the tag
through its GitHub hook. No token is stored in the repository.

## Repository settings

The one-time setup was done before 0.1.0: the repository is public, the
package is on Packagist, and the README carries the Packagist badges. Keep
the package auto-updated through Packagist's GitHub hook. What remains relevant is to keep these settings
as they are, and to check them when something changes (a new admin, a renamed
check):

- **Branch protection for `main`:** a pull request is required, the required
  status check is **`CI passed`** (the summary job in `ci.yml`; the name must
  match exactly), force pushes and deletion are blocked, and only squash
  merging is allowed. The **"Official Schematron"** job of `oracle.yml` is
  deliberately **not** a required check (it needs Docker and downloads, and
  runs only when validation can have changed), so a reviewer must see it green
  before merging a pull request that changes rules, readers, writers, the
  builder or the model.
- **Tag protection** (ruleset on `v*`): only maintainers create, update or
  delete release tags.
- **Private vulnerability reporting** stays enabled; SECURITY.md and
  CODE_OF_CONDUCT.md send reporters there.
- **Actions permissions:** default workflow permissions read-only; the release
  job asks for `contents: write` itself. First-time contributors from forks
  need approval.
- **Labels** used by the issue forms: `bug` and `country`.
- **Dependabot** reads `.github/dependabot.yml` by itself.

## Every release

1. **Prepare the changelog in a pull request.** On a branch such as
   `chore/release-X.Y.Z`, rename `## [Unreleased]` in CHANGELOG.md to
   `## [X.Y.Z] - YYYY-MM-DD` (today's date) and add a new, empty
   `## [Unreleased]` above it. Read the section once more as a user would:
   every `Changed` entry must say what to do. Check that
   `extra.branch-alias` in composer.json names the line being released
   (`dev-main` → `X.Y.x-dev`, for example `0.2.x-dev` for 0.2.0).
2. **Merge** the pull request when `CI passed` is green. Check that the last
   "Oracle" workflow run on `main` (weekly, or started by hand under
   Actions → Oracle → Run workflow) is green too: the release workflow runs
   CI, not the oracle.
3. **Tag the merge commit on `main`** and push the tag:

   ```bash
   git switch main
   git pull --ff-only
   git tag -a vX.Y.Z -m "vX.Y.Z"
   git push origin vX.Y.Z
   ```

4. **Watch the release workflow** (Actions → Release). It fails, and publishes
   nothing, when:
   - the tag is not `vMAJOR.MINOR.PATCH` or `vMAJOR.MINOR.PATCH-suffix`,
   - CHANGELOG.md has no heading `## [X.Y.Z] - YYYY-MM-DD` (a heading still
     reading `- unreleased` fails too),
   - the tagged commit is not on `main`,
   - any CI job fails on the tagged commit.

   To fix a failed release, delete the tag (`git push origin :refs/tags/vX.Y.Z`
   and `git tag -d vX.Y.Z`), fix `main` through a pull request and tag again.
   Never move a tag that has been published to Packagist.
5. **Check the GitHub Release**: the notes are the changelog section. A version
   with a suffix (`v0.2.0-beta.1`) is published as a pre-release and not marked
   "latest".
6. **Check Packagist**: the version appears on
   https://packagist.org/packages/martive/einvoice within a few minutes. If it
   does not, use "Update" on the package page and check that the package is
   still auto-updated (its page shows a warning otherwise).
7. **Bridges**: if the release breaks or extends something the bridges use,
   release them too (see below).

## Versioning

- [Semantic Versioning](https://semver.org/). Tags are `vX.Y.Z`; pre-releases
  `vX.Y.Z-alpha.N`, `-beta.N`, `-rc.N`.
- **Before 1.0:** a breaking change raises the minor version (0.2 → 0.3); new
  features and fixes that break nothing raise the patch version (0.2.0 → 0.2.1).
  Users are expected to require `^0.2`, which Composer reads as `>=0.2.0 <0.3.0`.
  Every break is listed in CHANGELOG.md under `Changed` or `Removed`.
- **From 1.0:** breaking changes only in a major version.
- `extra.branch-alias` names the minor line `main` is heading for. After
  X.Y.0, it stays `X.Y.x-dev` while `main` only gets changes for patch
  releases; the first pull request that brings a breaking change (and so the
  next minor) raises it to `X.(Y+1).x-dev`.
- What counts as the public API: everything not marked `@internal`. Classes
  marked `@internal` may change in any release.
- Dropping a PHP version that no longer gets security fixes is allowed in a
  minor release before 1.0 (docs/decisions.md) and is listed in the changelog.
- A change of a rule's severity because Peppol or CEN changed it (for example
  the Slovak rules becoming fatal) is a behaviour change: release it in a minor
  version and describe it under `Changed`.

## Bridge packages

`martive/einvoice-symfony` (repository `martivesro/einvoice-symfony`) and
`martive/einvoice-laravel` (`martivesro/einvoice-laravel`) are released from
their own repositories, with their own changelogs and tags, in the same way.

- A bridge's **minor version follows the core's minor version**: bridge 0.2.x
  requires `martive/einvoice: ^0.2`, bridge 0.3.x will require `^0.3`. When the core
  releases a new minor version, release the matching bridge minor version
  after the core is on Packagist, even if the bridge needs no code change
  (only the constraint).
- Patch versions are independent: a bridge fix does not need a core release
  and the other way round.
- Before a bridge release, replace any `path` repository used for local
  development in its composer.json with the released core version.

## New Peppol and CEN rule releases

OpenPeppol publishes a new release of Peppol BIS Billing 3.0 (the validation
artefacts) about twice a year, in spring and in autumn; the CEN EN 16931
artefacts and KoSIT's XRechnung Schematron are updated on their own
schedules. Watch all three. For each release:

1. Read the release notes: new rules, removed rules, changed severities,
   changed code lists, and the date the release comes into force.
2. Open an issue listing the changes that affect this library.
3. Change the rules (CONTRIBUTING.md, "Add or fix a validation rule") and the
   embedded code lists (`Validation\CodeList`). Follow the release **in force**:
   do not anticipate a change before its date. Update the release and artefact
   version named at the top of docs/rules.md.
4. Release a new minor version before the date the Peppol release comes into
   force, and say in CHANGELOG.md which Peppol / CEN release it follows.
5. The example files fetched by `bin/fetch-official-fixtures` come from the
   `master` branch of the Peppol repository, so CI tests against the newest
   examples as soon as they are published; a failure there is often the first
   sign of a new release.

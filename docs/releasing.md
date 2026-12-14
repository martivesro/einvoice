# Releasing

The maintainer's checklist. Releases are cut from `main` by pushing a tag; the
[release workflow](../.github/workflows/release.yml) checks the tag, runs the
full CI on the tagged commit and publishes a GitHub Release whose notes are the
matching section of [CHANGELOG.md](../CHANGELOG.md). Packagist reads the tag
through its GitHub hook. No token is stored in the repository.

## One-time setup

Done once, by a repository and organisation admin, before the first release.

1. **Make the repository public** (Settings → General → Danger Zone → Change
   visibility). Before that, check the git history holds nothing that must not
   be public.
2. **Branch protection for `main`** (Settings → Branches or Rules → Rulesets):
   require a pull request, require the status check **`CI passed`** (the summary
   job in `ci.yml`; the name must match exactly), block force pushes and
   deletion. Allow squash merging only (Settings → General → Pull Requests).
3. **Tag protection** (Rules → Rulesets, target tags `v*`): only maintainers may
   create, update or delete release tags.
4. **Private vulnerability reporting** (Settings → Security → "Private
   vulnerability reporting" → Enable). SECURITY.md and CODE_OF_CONDUCT.md send
   reporters there; without it the "Report a vulnerability" button does not
   exist.
5. **Dependabot**: `.github/dependabot.yml` is picked up by itself. Optionally
   enable Dependabot alerts and security updates under Settings → Security.
6. **Labels** used by the issue forms: `bug` exists by default; create
   `country`.
7. **Actions permissions** (Settings → Actions → General): keep the default
   workflow permissions read-only. The release job asks for `contents: write`
   itself. For pull requests from forks, "Require approval for first-time
   contributors" is a sensible setting.
8. **Submit the package to Packagist**: sign in at https://packagist.org with
   a GitHub account that has admin rights on the repository, "Submit", enter
   `https://github.com/martivesro/einvoice`. The package name comes from
   `composer.json` (`martive/einvoice`).
9. **Enable automatic updates on Packagist**: connect the Packagist account to
   GitHub (Profile → Settings → "Connect GitHub") so Packagist installs its
   GitHub hook for the repository, or add the webhook by hand as Packagist's
   instructions on the package page describe. The package page must no longer
   show the "not auto-updated" warning.
10. **Badges**: once the package is on Packagist, add the Packagist badges to
    the top of the README, next to the CI badge:

    <!--
    [![Latest version](https://img.shields.io/packagist/v/martive/einvoice)](https://packagist.org/packages/martive/einvoice)
    [![PHP version](https://img.shields.io/packagist/dependency-v/martive/einvoice/php)](https://packagist.org/packages/martive/einvoice)
    [![Downloads](https://img.shields.io/packagist/dt/martive/einvoice)](https://packagist.org/packages/martive/einvoice)
    -->

    They are left out until then because they show errors for a package
    Packagist does not know.

## Every release

1. **Prepare the changelog in a pull request.** On a branch such as
   `chore/release-0.2.0`, rename `## [Unreleased]` in CHANGELOG.md to
   `## [X.Y.Z] - YYYY-MM-DD` (today's date) and add a new, empty
   `## [Unreleased]` above it. For 0.1.0, replace `- unreleased` in the
   prepared heading with the date. Read the section once more as a user would:
   breaking changes must say what to do. If the version is a new minor, also
   raise `extra.branch-alias` in composer.json (`dev-main` → `X.Y.x-dev`).
2. **Merge** the pull request when `CI passed` is green.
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
   does not, use "Update" on the package page and check the hook (one-time
   setup, step 9).
7. **Bridges**: if the release breaks or extends something the bridges use,
   release them too (see below).

## Versioning

- [Semantic Versioning](https://semver.org/). Tags are `vX.Y.Z`; pre-releases
  `vX.Y.Z-alpha.N`, `-beta.N`, `-rc.N`.
- **Before 1.0:** a breaking change raises the minor version (0.1 → 0.2); new
  features and fixes that break nothing raise the patch version (0.1.0 → 0.1.1).
  Users are expected to require `^0.1`, which Composer reads as `>=0.1.0 <0.2.0`.
  Every break is listed in CHANGELOG.md under `Changed` or `Removed`.
- **From 1.0:** breaking changes only in a major version.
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

- A bridge's **minor version follows the core's minor version**: bridge 0.1.x
  requires `martive/einvoice: ^0.1`, bridge 0.2.x requires `^0.2`. When the core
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
artefacts are updated on their own schedule. Watch both. For each release:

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

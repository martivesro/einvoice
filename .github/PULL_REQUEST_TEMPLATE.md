## What and why

<!-- What does this change, and why? Link the issue: "Closes #123". -->

## Checklist

- [ ] One topic; the branch is named `fix/…`, `feat/…`, `docs/…` or `chore/…`
- [ ] `composer check` passes locally (code style, PHPStan, PHPUnit), with the `bin/fetch-*` fixtures downloaded
- [ ] Tests cover the change; new test data is invented, not taken from a real invoice
- [ ] No official Schematron, XSLT, XSD or example file is copied into the repository
- [ ] New model properties are at the end of their constructor, with a default, and carry their BT/BG number
- [ ] docs/rules.md or docs/formats.md updated, if rules or reading changed
- [ ] CHANGELOG.md has a line under `## [Unreleased]`, if users notice the change
- [ ] Breaking changes are described in CHANGELOG.md and below

<!--
By opening this pull request you confirm that you have the right to submit it
under the MIT licence (see CONTRIBUTING.md, "Licensing").
-->

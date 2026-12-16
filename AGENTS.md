# ShiftFlow repository instructions

## Language and learning notes

- Write repository documentation, code comments, and commit messages in English. Product translations belong in locale files.
- Store personal learning notes alongside the repository, outside the Git working tree.

## Commit history

- Use Conventional Commits for every new commit. Write the subject in English using `<type>(<scope>): <summary>`. Omit the scope when the change has no clear single area.
- Use an imperative summary that describes what the commit changes. Keep each commit focused on one related change.
- Choose the type by intent. Use `feat` for a new capability, `fix` for a bug, `docs` for documentation, `refactor` for internal changes that preserve behavior, `test` for tests, `build` for build tooling or dependencies, and `ci` for CI changes.
- Add a `BREAKING CHANGE:` footer with migration details for an incompatible change.

Examples

- `build(docker): add local Compose stack`
- `docs(sf-01): record local setup and verification`
- `feat(leave): add leave request submission`
- `fix(approvals): prevent duplicate decisions`

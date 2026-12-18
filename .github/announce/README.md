# Announce inputs

Per-release inputs consumed by the `announce` job in
`.github/workflows/release-zip.yml` via `.github/scripts/announce-release.sh`.
Create these files during release prep (see `.devin/skills/release-prep/SKILL.md`):

- `<tag>.ja.md` — Japanese article body (Markdown) used as the JA draft content.
- `<tag>.en.md` — English article body (Markdown) used as the EN draft content.
- `<tag>.ja.txt` — single-line JA highlight appended to the JA post title after `｜`.
- `<tag>.en.txt` — single-line EN highlight appended to the EN post title after ` | `.

`<tag>` is the release tag including the `v` prefix (e.g. `v1.1.3`).
The body files are required for draft creation; missing or empty files are skipped.
The title highlight files are optional.

## Article body style

Write for product users, not developers:

- Use plain `##` headings. Do not use emoji in headings.
- Keep the article short: normally 2–4 sections, with short paragraphs and at most one compact bullet list.
- Lead with the user-visible problem or benefit, not the implementation cause.
- Explain any user action clearly (for example, when a re-import or rebuild is needed).
- Omit internal maintenance, dependency updates, workflow changes, and developer-only hooks unless users need to act.
- Do not repeat the fixed introduction, product link, or GitHub release link; the workflow adds them.
- Keep detailed technical explanations in `docs/changes.md` and the GitHub release notes.

## Correcting an existing draft

After a correction to these files is merged into `main`, use the manual
`Update Announcement Post` workflow to update an existing draft instead of
creating a duplicate. Enter the release tag, language, and existing WordPress
post ID. The post IDs created by the release workflow are written to the
`Announce Release` job log (for example, `English draft created: id=5084`).

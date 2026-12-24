---
name: ui-ux-pro-max
description: Search the local UX catalog for WorkDesk form validation, tables, charts, navigation, accessibility and responsive patterns. Use for targeted design decisions and Laravel, Blade, Livewire or Tailwind implementation guidance.
---

# UI/UX Pro Max for IK WorkDesk

Follow the anti-slop workflow in the project AGENTS.md before UI work. Match the existing WorkDesk surface and the user's design brief. Search results are optional references. Keep Filament components, permissions, workflow states and the project's language conventions intact.

## Search the local catalog

Run Python 3 from the project root. Use short, generic English queries without private project data. Pick the smallest search that answers the question.

```powershell
python -B -X utf8 .agents/skills/ui-ux-pro-max/scripts/search.py "error summary validation" --domain ux -n 3
python -B -X utf8 .agents/skills/ui-ux-pro-max/scripts/search.py "livewire validation" --stack laravel -n 3
python -B -X utf8 .agents/skills/ui-ux-pro-max/scripts/search.py "table overflow" --stack html-tailwind -n 3
python -B -X utf8 .agents/skills/ui-ux-pro-max/scripts/search.py "monthly trend" --domain chart -n 3
```

- For usability and accessibility, search one observable outcome at a time. Use [quick reference](references/quick-reference.md) for the underlying guidance and [pro rules](references/pro-rules.md) for relevant touch and interaction checks.
- For implementation, the Laravel catalog covers Blade and Livewire. Verify Filament 5 behavior in the actual resource, page and rendered markup. Check which framework renders the requested page before applying stack guidance. Portal APCA can also render Rust templates.
- For visual exploration requested by the user, choose `--domain style`, `color`, `typography`, `icons` or `product`. Use `--design-system -f markdown` only for a requested broader design proposal. Preserve the existing theme for routine changes. Use `--help` for other options.
- Verify the top matches against the task. If results miss the problem, narrow the query or specify a different domain. State when the catalog has no relevant match.
- Keep results on stdout by default. Save files or previews only when requested, using an explicit `--output-dir`. Never overwrite an existing design with `--force` without explicit permission.

For implementation or review, run the applicable project delivery checks. A catalog match alone cannot establish accessibility or visual correctness.

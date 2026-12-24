# IK WorkDesk

Laravel and Filament application. Preserve existing business behavior and access controls when changing presentation. Follow the user's requested scope.

<!-- antislop:start -->
## Anti-slop

For UI, copy, accessibility, responsive layout, or code comment work, read `.agents/skills/antislop/SKILL.md` first, followed by the relevant skill:

- UI and visual design: `.agents/skills/antislop-ui/SKILL.md`
- Copy and interface text: `.agents/skills/antislop-copywriting/SKILL.md`
- Accessibility and interaction: `.agents/skills/antislop-human/SKILL.md`
- Responsive layout: `.agents/skills/antislop-layoutmobile/SKILL.md`
- Code comments: `.agents/skills/antislop-code/SKILL.md`

References to `antislop.md` in the packaged skills mean `.agents/skills/antislop/SKILL.md` in this project. The skills are already installed; skip the first-run installation wizard.

Before UI work, establish whether anti-slop applies during implementation or as an audit after implementation. Reuse a choice already supplied by the user. Read `DESIGN.md` if present, or use the user's explicit design brief; installing these skills alone does not establish a new visual direction or authorize a redesign.

Run the applicable delivery checks when implementing or auditing UI. Installation details and the pinned upstream revision are in `.agents/ANTISLOP.md`.
<!-- antislop:end -->

## WorkDesk skills

Select the relevant skill for the requested work. The UI skills supplement the anti-slop workflow above. Keep the existing Filament components, visual identity, authorization checks and approval rules unless the user requests a specific change.

- For local UX references on forms, tables, charts or navigation, use `.agents/skills/ui-ux-pro-max/SKILL.md`.
- For shared CSS variables and component states, use `.agents/skills/design-system/SKILL.md`.
- For a requested UI or accessibility audit, use `.agents/skills/web-design-guidelines/SKILL.md` and include its findings in the same audit.
- For explicit threat modeling requests, use `.agents/skills/security-threat-model/SKILL.md`.

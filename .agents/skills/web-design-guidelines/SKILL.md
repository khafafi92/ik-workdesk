---
name: web-design-guidelines
description: Audit WorkDesk UI and accessibility against the bundled Web Interface Guidelines when asked to review a page, component or interaction. Report actionable findings with source locations.
metadata:
  author: vercel
  version: "1.1.0"
  argument-hint: <file-or-pattern>
---

# Web Interface Guidelines for IK WorkDesk

Follow the project AGENTS.md anti-slop workflow first. Use the requested screen, route, files or pattern as the review scope. Resolve the relevant source files from the route or Filament resource when possible.

1. Read the bundled [guidelines](references/command.md) locally. Substitute the review scope for `$ARGUMENTS`.
2. Apply the relevant rules to Blade, Filament, Livewire, Alpine and CSS. Interpret framework examples by their rendered behavior. Verify labels, focus, keyboard interaction and responsive behavior in the browser when possible. Distinguish observed problems from checks that still need runtime confirmation.
3. Trace findings to editable project source. Avoid editing compiled assets or vendor packages. Preserve role visibility, authorization and approval behavior.
4. Combine findings with the anti-slop report, deduplicate overlaps and include priority, `file:line`, impact and a suggested correction. Use the user's requested format when supplied. A review alone authorizes no fixes.

## Local reference

[Upstream snapshot](https://github.com/vercel-labs/web-interface-guidelines/blob/434b7f91364665f2f733b310ec54809bf8f37937/command.md)

SHA-256 with LF line endings is `d246b026f4f29b5823a9cc857f9edf3d2507002e055e32040cadeaf3b38e0234`.

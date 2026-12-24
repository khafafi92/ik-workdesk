---
name: design-system
description: Review or standardize shared CSS variables, spacing, typography, color and component states across IK WorkDesk Blade and Filament views. Use for design token and component consistency tasks.
license: MIT
metadata:
  author: claudekit
  version: "1.0.0"
---

# WorkDesk design system

Follow the anti-slop instructions in the project AGENTS.md first. Use the existing theme and the user's brief to decide which differences are intentional.

## Trace the styles

1. Locate the affected view or Filament component and its loaded styles. Start with `resources/css/panel-bundle.css` for panel imports. Check the actual layout for vendor and Portal APCA pages, which can use different stylesheets.
2. Compare the component with an equivalent in the same surface. Inspect inherited CSS variables, Tailwind utilities, responsive variants, focus, validation and disabled states. Check light and dark themes where supported.
3. Reuse existing variables. When standardization is requested, map repeated raw values to their purpose and then to component-specific variables only where independent overrides are needed. Keep changes within the requested modules. Preserve the distinction between hidden, disabled and unauthorized actions.
4. Check the affected views using the project delivery checks. Report any browser states that could not be verified.

## Local tools

From the project root, choose a directory within scope. These checks only read files.

```powershell
node .agents/skills/design-system/scripts/validate-tokens.cjs --dir resources/css
node .agents/skills/design-system/scripts/validate-tokens.cjs --dir resources/views/filament
```

The scanner reports candidate colors and dimensions, including inline styles in `.blade.php`. It uses text patterns and can match links, data or comments. Inspect each result before recommending changes. Exit status 1 can indicate findings or an input error. Check the output. Avoid generated bundles and vendor code.

For an example of CSS generation, run the starter template through the generator on stdout. The sample palette is illustrative.

```powershell
node .agents/skills/design-system/scripts/generate-tokens.cjs --config .agents/skills/design-system/templates/design-tokens-starter.json
```

## References

- For token structure, see [architecture](references/token-architecture.md), [primitives](references/primitive-tokens.md), [semantic aliases](references/semantic-tokens.md) and [component variables](references/component-tokens.md).
- For control behavior, see [component specs](references/component-specs.md) and [states and variants](references/states-and-variants.md).
- For [Tailwind integration](references/tailwind-integration.md), check examples against the project's Tailwind 4 and Vite configuration before applying them.

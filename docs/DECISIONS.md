# Decision log

The canonical record of why the project is the way it is: the reasoning and the rejected alternatives behind decisions that have closed. It guards against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question or picking an approach, check here first. The path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record, or make the case to revisit it.

**When a decision closes, record the verdict in both places.** Capture the what, the why and the rejected alternatives here (the cross-ticket index) and in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two consistent. Put the full reasoning in the relevant `docs/` companion when the decision touches a documented area. The issue tracker stays the system of record for a single ticket's status.

## How to add an entry

Entries run oldest first, one per closed decision, so a new entry is appended to the end of the file. Keep it terse; the companion or the issue carries the depth.

Every entry heading is `## YYYY-MM-DD`, a space, and a short title. Leave exactly one blank line above each heading. The check (`decision-log` skill) fails on a heading dated earlier than the one before it, and on a heading that sits directly under the previous line.

```markdown
## YYYY-MM-DD <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the docs/ companion or the GitHub issue holding the full reasoning>
```

---

## 2026-11-30 Safe mode writes only the breadcrumb, FAQ and organization blocks (#107)

**Decision.** In safe mode the plugin leaves the page's inline schema in place and writes only `BreadcrumbList`, `FAQPage` and `Organization`, as the plugin header says. The code changes to match the header, not the header to match the code; the build is #113.

**Why.** Safe mode exists so the plugin does not add markup that collides with what the page already carries. When the decision was made, a provider page in safe mode carried two `Physician` blocks, the collision the mode is meant to prevent.

**Rejected.** Rewriting the header and the wiki to describe the old behavior: that keeps a mode whose only observable effect is a duplicate block on every provider and location page. Detecting FAQ questions from `<h3>` headings: not wanted, so the FAQ comment now describes only the `faq` and `faqs` repeater.

**Companion.** UAMS-Web/uams-enhanced-schema#107 (`## Decision`); the build is #113.

## 2026-12-19 The Integration suite runs at the floor and at current versions (#150)

**Decision.** CI tests two points, PHP 8.2 with WordPress 6.8 and the current versions, each from its own locked Integration setup running the same tests. It is built in this plugin first (#164) and then moved into the shared chain (`UAMS-Web/uams-ci-workflows#203`).

**Why.** The plugin header declares PHP 8.2 and WordPress 6.8, and no job ran its code on either: `floor-lint` catches syntax only, so a site at the floor was supported and never tested.

**Rejected.** Changing versions during the CI run. Running WordPress 6.8 on PHP 8.4 only, as some sibling plugins do.

**Companion.** UAMS-Web/uams-enhanced-schema#150 (`## Decision`); the build is #164.

## 2026-12-19 CI runs the WordPressCS security sniffs (#151)

**Decision.** This plugin runs the WordPressCS security sniffs in CI with the shared `phpcs.xml.dist` template; the build is #165.

**Why.** It is a small one-time cost, it catches unsafe input or output added later, which Pint, Rector and PHPStan do not check, and it matches the shared guidance and sibling plugins.

**Rejected.** Recording that this plugin does not run them.

**Companion.** UAMS-Web/uams-enhanced-schema#151 (`## Decision`); the build is #165.

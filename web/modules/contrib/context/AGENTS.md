# Agent guidance for the Context module

Context (`drupal/context`, branch `5.x`) lets site builders define **contexts**:
named sets of **conditions** that, when they pass on a request, activate
**reactions** (place blocks, switch theme, add body classes, and so on).
Supports Drupal `^10.3 || ^11 || ^12`, so don't use core APIs newer than 10.3
without a fallback.

## Layout

| Path | What lives there |
| --- | --- |
| `src/Entity/Context.php` | The `context` config entity (`context.context.*`). |
| `src/ContextManager.php` | Service `context.manager`: loads, evaluates and caches contexts per request. |
| `src/ContextReaction*.php`, `src/Attribute/`, `src/Reaction/Annotation/` | The ContextReaction plugin type. |
| `src/Plugin/ContextReaction/` | Built-in reactions: `blocks`, `body_class`, `menu`, `page_template_suggestions`, `page_title`, `regions`, `theme`. |
| `src/Plugin/Condition/` | Extra core Condition plugins: `context` (any), `context_all`, `http_status_code`, `request_domain`, `request_path_exclusion`, `user_status`, `view_inclusion`. |
| `src/Reaction/Blocks/` | Blocks reaction support: `BlockCollection`, its add/edit/delete forms and controller. |
| `src/Hook/ContextHooks.php` | OOP hook implementations (where reactions other than Blocks/Theme/Menu execute). |
| `context.module` | `#[LegacyHook]` shims that call `ContextHooks`, for core versions without OOP hooks. |
| `modules/context_ui/` | Admin UI submodule: list builder, entity forms, condition/reaction library, Context inspector block. |
| `config/schema/context.schema.yml` | Schema for the entity and every condition/reaction this module ships. |
| `tests/src/{Kernel,Functional}`, `tests/modules/` | Tests (mostly Kernel) and their helper modules. |

## Core concepts

### The Context entity

- Config entity whose ID key is **`name`**, not `id` (`entity_keys: id = name`).
- Exported properties: `name`, `label`, `group`, `description`,
  `requireAllConditions`, `disabled`, `conditions`, `reactions`, `weight`.
- `conditions` is a core `ConditionPluginCollection` and `reactions` is a
  `ContextReactionPluginCollection`. Both are keyed by **plugin ID**, so a context
  holds at most one instance of each condition or reaction type.
- `addCondition()`/`addReaction()` inject a `uuid` so the collection exports the
  instance even when it has no other configuration. Keep that behaviour.
- `disable()` **toggles** the flag and saves. It does not always disable.
- `group` defaults to `Context::CONTEXT_GROUP_NONE`, and `weight` sets the order
  of evaluation and listing.
- The entity's form, list and access handlers are classes in `context_ui`,
  but `context.routing.yml` (in the base module) declares the routes. Changes
  to admin routes usually touch both modules.

### Evaluation (`ContextManager`)

- `getContexts()` loads every context once per request and sorts by weight.
- `getActiveContexts()` runs `evaluateContexts()` once per request and memoizes
  the result. Disabled contexts are skipped.
- `evaluateContextConditions()`:
  1. Applies runtime contexts to context-aware conditions (`applyContexts()`).
     If none of the conditions could get their contexts, the context is
     inactive.
  2. Resolves the conditions with `and` when `requireAllConditions` is set and
     `or` otherwise. A context with **no conditions is site-wide** (always
     active).
- `getActiveReactions($type)` filters by plugin ID or by class name.
  `getActiveReactions()` with no argument also drops Blocks reactions that have
  no blocks for the active theme.
- **Re-entrancy is the main hazard.** Conditions can call services that ask for
  active contexts again. The guards are:
  - `ContextManager::isEvaluating()`, which `ContextMenuActiveTrail` checks so it
    returns core's trail during evaluation.
  - `ThemeSwitcherNegotiator::$evaluated`, which prevents a loop between theme
    negotiation and evaluation.

  New code that runs during evaluation and reads active contexts needs a guard
  like these.

### Context-referencing conditions

`context` (any) and `context_all` take newline-separated context names that can
use `*` wildcards and a `~` prefix for negation. They re-evaluate the referenced
contexts through `evaluateContextConditions()`. `ContextManager::getContext()`
leaves the context being edited (the `{context}` route parameter) out of
wildcard matches. Shared logic lives in `ContextReferenceTrait`, which also
merges the referenced conditions' cache contexts.

### Reaction plugin type

- Manager: `plugin.manager.context_reaction`. Plugins live in the
  `Plugin/ContextReaction` namespace and implement `ContextReactionInterface`,
  usually by extending `ContextReactionPluginBase`.
- Discovery accepts the `#[ContextReaction]` attribute (preferred) and the
  legacy `@ContextReaction` annotation. `context_reaction_annotation_test`
  covers the annotation path.
- Plugins must provide `summary()`, `execute()` and the configuration form
  methods. The base class adds `id` to the configuration and sets the default
  `saved => FALSE`.
- **A reaction does nothing just by being active.** Code elsewhere has to call
  `getActiveReactions('<id>')` and apply the result. A new reaction therefore
  needs that wiring (usually a hook in `ContextHooks`) plus a
  `reaction.plugin.<id>` schema entry.

### Where each reaction is applied

| Reaction | Applied in |
| --- | --- |
| `blocks` | `BlockPageDisplayVariantSubscriber` switches the page variant to `context_block_page` (`ContextBlockPageVariant`), which calls `Blocks::execute()`. With `include_default_blocks`, core's `block_page` variant is built too and its regions are merged in. |
| `theme` | `ThemeSwitcherNegotiator` (priority 1000). Accepts the values `_admin` and `_default`. |
| `menu` | `ContextMenuActiveTrail` overrides `getActiveLink()`. |
| `body_class`, `page_title`, `regions` | `ContextHooks::preprocessHtml()` (`page_title` also in `preprocessPageTitle()`). |
| `page_template_suggestions` | `ContextHooks::themeSuggestionsPageAlter()`. |

Unconfigured or empty reactions must be harmless. For example, an empty page
title must not blank out the existing title. Several recent fixes were for this.

### Blocks reaction details

- Blocks are stored in the reaction config under `blocks`, keyed by UUID. Each
  block's config includes `uuid`, `id` (block plugin), `region`, `theme`,
  `weight`, `context_id`, `custom_id` and `css_class`.
- `context_id` must match the owning context.
  `ContextHooks::contextPresave()` rewrites it, which matters for duplicated
  contexts.
- Access mirrors core's `BlockAccessControlHandler`: apply the runtime
  contexts, then call `access()`. A `MissingValueContextException` leads to
  forbidden access that can still be cached. Any other `ContextException` leads
  to forbidden access with `max-age 0`.
- Rendering uses `#lazy_builder` (`Blocks::lazyBuilder`) and `#pre_render`, the
  same way core's block module does. Main content and title blocks are built
  eagerly and never cached. A block's cacheability is deliberately **not**
  promoted to the page, so that placeholdering works
  (`BlocksReactionPlaceholderingTest`).
- `hook_block_build_alter()` is invoked for context-placed blocks too.

### Menu active trail override

`ContextServiceProvider` swaps the **class** of `menu.active_trail` to
`ContextMenuActiveTrail`, but only if the class is still core's
`MenuActiveTrail`. It does not add constructor arguments or method calls, so it
stays compatible with other overrides. The context manager is fetched lazily
from the container.

- The trail cache ID includes the IDs of active contexts that have a menu
  reaction.
- The service is lazy, so `src/ProxyClass/ContextMenuActiveTrail.php` exists.
  If you change the public API, regenerate it with
  `core/scripts/generate-proxy-class.php`.
- `ContextHooks::formAlter()` warns in the UI when another module has replaced
  the service.

### Caching

- `hook_page_attachments` adds the `context` entity **list cache tag to every
  page**. Saving any context invalidates all cached pages, the same way core's
  `config:block_list` works. This is intentional, so don't narrow it.
- Conditions must report correct cache contexts. Context-referencing
  conditions inherit the cache contexts of the contexts they reference.

## Making changes

- **Config schema:** any new or changed condition or reaction setting needs a
  schema entry. `ContextConfigSchemaTest` and strict schema checking in tests
  catch omissions.
- **Updates:** use `hook_update_N` in `context.install` (the latest is `8005`)
  and post-update functions in `context.post_update.php`. Updates that change
  stored contexts should report what they changed in the update message.
  Prefer disabling a context to silently changing what it matches. See
  `context_post_update_update_node_type_conditions()` for the pattern.
- **Hooks:** add new hooks to `ContextHooks` with `#[Hook]`, and add a matching
  `#[LegacyHook]` shim in `context.module` while core 10.3 is supported.
- **Defensive input handling:** stored config often has `NULL` or missing keys
  (contexts made in code, older exports, other modules reusing the `context`
  route parameter). Cast and null-check before string functions, because PHP
  8.1+ deprecations for `NULL` arguments are a recurring source of issues.
- **Dependency injection:** use it in new code. The remaining `\Drupal::`
  calls (in the entity, `ContextMenuActiveTrail`, and the static block
  callbacks) are deliberate.

## Testing and checks

- GitLab CI uses the standard drupal.org templates (`.gitlab-ci.yml`) with
  previous/next minor and major core versions enabled. Validation failures
  are not allowed.
- Prefer **Kernel tests** for new behaviour and put fixtures in
  `tests/modules/<name>`. Existing tests show how to build contexts in code
  and assert active reactions.
- Static analysis: `phpstan.neon` (level 0), PHPCS (Drupal/DrupalPractice) and
  cspell. Add legitimate new words to `.cspell-project-words.txt`.
- Locally with the DDEV module-developer commands, run from **this module's
  directory**, not the site root:
  - `ddev checks` and `ddev checks-fixes` run all linters, and if all linters
    pass. phpunit tests will automatically be run too.
  - `ddev phpunit tests/src/Kernel/SomeTest.php` runs a test.
  - Running PHPUnit directly via `ddev exec` needs
    `SIMPLETEST_DB=sqlite://localhost//tmp/st.sqlite`.

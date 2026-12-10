# Change log

All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).

## Unreleased

### Added

- `ContextManager::setActiveContexts()`, `unsetActiveContexts()` and
  `isActiveContext()` make contexts active or inactive from code for the
  current request, whatever their conditions (#3263552). See "Setting contexts
  from code" in the README for when to call them and how they affect caching.

## 5.0.0-rc3

### Changed

- Blocks placed by the Blocks reaction are now built through a lazy builder,
  the same way core builds blocks placed in the block layout (#2919934).
  A placed block's cacheability now stays on the block instead of being added
  to the whole page.

  - **Placeholdering:** blocks that vary per user or session, or that have a
    max-age of 0, are now placeholdered. With BigPipe they are streamed after
    the rest of the page. JavaScript that expects their markup on page load
    should use `Drupal.behaviors`.
  - **Page caching:** such blocks no longer make the whole page uncacheable
    in Dynamic Page Cache for authenticated users.
  - **`hook_block_build_alter()`:** for blocks placed by Context, the build no
    longer contains `#theme`, `#block`, `#configuration` or
    `#contextual_links`. They are added later, in the lazy builder, as in core.
  - **`hook_block_view_alter()`:** now runs inside the lazy builder. Set
    `#create_placeholder` or cacheability in `hook_block_build_alter()`
    instead.
  - **`Blocks::preRenderBlock()`** is now static. Subclasses that override it
    must declare it static too.

- Contexts that use the "Node type" condition (`node_type`) are updated to
  use the "Content type" condition (`entity_bundle:node`) (#3375019). Core
  removed the `node_type` condition plugin in Drupal 10.0.

  - **Database updates:** run them after updating. The update lists the
    contexts it changed.
  - **Config in code:** export config after running updates and commit it
    before deploying. Otherwise `drush deploy`, which runs updates and then
    imports config, brings back the old `node_type` condition from the
    config sync directory.
  - **Contexts with both conditions:** a context can't have two "Content
    type" conditions, and merging them isn't equivalent when either is
    negated. For a context that already has one, the update removes the
    "Node type" condition and disables the context, so it doesn't apply more
    widely than before. The removed content types are listed in the update
    message, added to the context's description, and logged as a warning
    (type `context`) so they show up in Recent log messages on automated
    deployments. Add them to the "Content type" condition if needed, then
    enable the context. (A context left with a `node_type` condition breaks
    every page, including the Context admin UI, even when it is disabled.)
  - **Sites with their own `node_type` condition:** if any module still
    provides a condition plugin with the ID `node_type`, the update changes
    nothing, because those contexts still work.
  - **Config shipped in modules, profiles or recipes:** isn't updated.
    Replace `node_type` with `entity_bundle:node` there.

- Creating, saving or deleting any context now invalidates every cached
  page (#3263018). Context adds the `config:context_list` cache tag to every
  page, the same way core adds `config:block_list` for blocks.

  Before this change, only the Blocks reaction added cache tags to the page.
  Pages changed by other reactions, such as Theme, Regions, Body class and
  Page title, could stay in the page cache after a context was edited and
  show stale output. Sites that save contexts often, for example from custom
  code, will now see the page cache cleared on each save. See "Saving a
  context clears every cached page" in the README.

- Added config schema for keys that reactions already store: `saved` on
  every reaction, the Regions reaction's `regions`, the Menu reaction's
  `menu`, and `third_party_settings` on blocks placed by the Blocks
  reaction (#3635055).

  When config with schema is saved, `Config::save()` casts each value to its
  schema type. Before this change these keys were stored exactly as
  submitted. Now they are cast when a context is saved, which affects:

  - **Third-party settings on placed blocks:** they are cast to the schema
    that the providing module declares for
    `block.block.*.third_party.<module>`. For example, a checkbox submitted
    as `1` is stored as `true` if that module declares the setting as a
    boolean. Code that compares these values strictly (`=== 1`) may need
    updating.
  - **Existing contexts:** stored values aren't cast until the context is
    saved again, so contexts saved before and after this release may store
    different types. No update hook is needed.
  - **Config exports:** a context saved again may show a small diff, from
    the casting and from mapping keys being sorted into schema order.
  - **Tests in other modules:** a module that adds third-party settings to
    Context's block form without declaring
    `block.block.*.third_party.<module>` schema will see missing-schema
    errors in kernel and functional tests that save a context.

- The Menu reaction now takes effect (#3343912). Since #3231646 Context never
  replaced core's `menu.active_trail` service, so the reaction did nothing and
  saving it always showed a "different menu service provider" warning.

  - **Existing contexts:** Menu reactions that were saved while the reaction
    did nothing will start changing the active trail of their menus. Review
    contexts with a Menu reaction before updating.
  - **Database updates:** run them after updating. Update 8005 lists the
    contexts that have a Menu reaction, and running updates rebuilds the
    container, which is when the service is replaced.
  - **Other overrides:** if another module already replaces
    `menu.active_trail`, Context still leaves it alone and the warning remains.
  - **`ContextMenuActiveTrail`:** no longer overrides the constructor, so
    core's constructor arguments are passed unchanged. It loads the context
    manager from the container when first needed; `setContextManager()` can
    set it instead. Subclasses that call `parent::__construct()` with a
    context manager must be updated.
  - **Reaction form:** menu items are grouped by menu, and menus themselves
    can't be selected. At most one item per menu can be selected; contexts
    that store more than one will show a validation error when saved again.
    Stored menu roots and links that no longer exist are ignored.
  - See "Menu reaction" in the README.

- Conditions that read the menu active trail, such as the one from the
  Menu Condition module, no longer cause endless recursion and a white screen
  (#3267257). This happened with any context using such a condition, even when
  no context had a Menu reaction.

  - **What the condition sees:** while contexts are being evaluated, the
    condition gets core's active trail, without changes from Menu reactions.
    Menu reactions depend on which contexts are active, so they can only apply
    once evaluation is done.
  - **`ContextManager::isEvaluating()`:** new method, TRUE while
    `evaluateContexts()` is running.

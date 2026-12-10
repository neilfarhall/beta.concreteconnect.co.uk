# Context

Context allows you to manage contextual conditions and reactions for different
portions of your site. You can think of each context as representing a "section"
of your site. For each context, you can choose the conditions that trigger this
context to be active and choose different aspects of Drupal that should react
to this active context.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/context).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://www.drupal.org/project/issues/context).


## Table of contents

- Requirements
- Conditions
- Reactions
- Installation
- Configuration
- Setting contexts from code
- Maintainers


## Requirements

This module requires no modules outside of Drupal core.


# Conditions

Context for Drupal 8 uses the built in condition plugins supplied by Drupal
through the [Plugin API](https://www.drupal.org/developing/api/8/plugins).
So any conditional plug-ins supplied by other modules can also be used with
context.


# Reactions

Reactions for the context module are defined trough the new Drupal 8
[Plugin API](https://www.drupal.org/developing/api/8/plugins).

The context module defines a plugin type named Context Reaction that you can
extend when creating your own plugins.

A context reaction requires a configuration form and execute method. The
execution of the plugin is also something that will have to be handled by the
author of the reaction.

### Menu reaction

The Menu reaction sets which menu item Drupal treats as the current page while
the context is active. Use it for pages that have no menu item of their own,
for example to highlight "News" in the main menu on every article.

The selected item and its parents become the menu's active trail. Themes use
the active trail to style menu items, and menu blocks use it to decide which
items to expand, including blocks that start below the top menu level.

Each selected item applies only to its own menu, and replaces the item Drupal
would otherwise match from the current page. Menus with no selected item are
not changed. The items are grouped by menu. You can select one item in each of
several menus, but at most one item per menu. If more than one active context
sets an item in the same menu, the context with the lowest weight wins.

The Menu reaction does not change:

 * The `is-active` class on links, which Drupal adds based on the current URL.
 * Drupal core's breadcrumb, which is built from the URL path.

The Menu reaction works by replacing Drupal's `menu.active_trail` service. If
another module has already replaced that service, Context leaves it alone, and
saving a context with a Menu reaction shows a warning that the reaction will
not work. After updating Context, run database updates (or rebuild caches) so
that the service is replaced. The update lists the contexts that have a Menu
reaction, so you can review them.

Conditions that read the menu active trail, such as the one from the
[Menu Condition](https://www.drupal.org/project/menu_condition) module, can be
used in contexts. While conditions are evaluated they see Drupal core's active
trail, not one changed by a Menu reaction, because Menu reactions only apply
once Context knows which contexts are active. So a condition can't match a
trail that a Menu reaction sets.


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).


## Configuration

1. Navigate to Administration > Extend and enable the module and the
   submodule Context UI.
2. Navigate to Administration > Structure > Context to associate menus,
   views, blocks, etc. with different contexts.
3. Select "Add context" to add general details for a new context. Save.
4. Add conditions. When there are no added conditions the context will be
   considered sitewide.
5. Add reactions.
6. Save and continue.


## Setting contexts from code

Custom code can make contexts active or inactive for the current request,
whatever their conditions, through the `context.manager` service:

```php
$context_manager = \Drupal::service('context.manager');
$context_manager->setActiveContexts(['context_1', 'context_2']);
$context_manager->unsetActiveContexts(['context_3']);
if ($context_manager->isActiveContext('context_1')) {
  // ...
}
```

Disabled contexts are never made active. Each reaction is applied once, at
its own point in the request: the Theme reaction when the theme is
negotiated, which can happen before a controller runs, and the others while
the page is rendered. To affect them all, call these methods from a
`KernelEvents::REQUEST` event subscriber that runs after routing (priority
below 32). They can't be called from a condition, while the contexts are being
evaluated.

Context doesn't know why your code set a context, so it can't tell the page
caches. Add the cache contexts your decision depends on to the render arrays
your code returns. For anonymous pages served from the Internal Page Cache,
trigger the `page_cache_kill_switch` service.

The "Context (any)" and "Context (all)" conditions evaluate the contexts they
reference by those contexts' own conditions, so they don't see contexts set or
unset from code.


## Known Issues

### Blocks reactions and Canvas

The Blocks reaction works by replacing the page display variant (the plugin
that builds a page's regions) with its own. Only one display variant can build
a page, and the module whose event subscriber runs last decides which one is
used.

The [Canvas](https://www.drupal.org/project/canvas) module (included in Drupal
CMS) selects its own page display variant, and its subscriber runs after
Context's. On sites where Canvas page variants are in use, for example when a
default page variant is set in `canvas.settings`, Canvas builds every front-end
page. Blocks placed by a Blocks reaction are then not shown, even though the
context is active. Blocks placed through the core Block layout are not shown
either.

Canvas does not render administration pages, so Blocks reactions still work
there. Other reactions, such as Body class, Page title and Theme, are not
affected.

To place blocks on front-end pages rendered by Canvas, use Canvas's own page
regions and templates instead of a Blocks reaction.


### Saving a context clears every cached page

Creating, saving or deleting any context invalidates every cached page on the
site, in the Internal Page Cache, the Internal Dynamic Page Cache and any
reverse proxy or CDN that honors cache tags. Context adds the
`config:context_list` cache tag to every page to do this.

Every page depends on every context. Each request evaluates the conditions of
all contexts, and reactions such as Theme, Regions, Body class and Page title
change the page without adding cache tags of their own. If only some pages
were tagged, editing a context could leave other pages showing stale output,
for example when its conditions change so that it now matches a page it did
not match before.

Drupal core does the same for blocks: placing, editing or removing any block
clears every cached page, through the `config:block_list` cache tag.

Contexts usually change only when an administrator edits them, so this rarely
matters. If your site saves contexts often, for example from custom code that
runs on a schedule or on user actions, expect each save to clear the page
cache.

## Maintainers

- Bostjan Kovac - [boshtian](https://www.drupal.org/u/boshtian)
- Colan Schwartz - [colan](https://www.drupal.org/u/colan)
- Frank Febbraro - [febbraro](https://www.drupal.org/u/febbraro)
- Chris Johnson - [tekante](https://www.drupal.org/u/tekante)
- Alex Barth - [alex_b](https://www.drupal.org/u/alex_b)
- emanaton - [emanaton](https://www.drupal.org/u/emanaton)
- Hunter Fox - [hefox](https://www.drupal.org/u/hefox)
- Jeff Miccolis - [jmiccolis](https://www.drupal.org/user/31731)
- Nedjo Rogers - [nedjo](https://www.drupal.org/u/nedjo)
- Patrick Settle - [patricksettle](https://www.drupal.org/u/patricksettle)
- Paulo Henrique Cota Starling - [paulocs](https://www.drupal.org/u/paulocs)
- Steven Jones - [Steven Jones](https://www.drupal.org/u/steven-jones)
- yhahn - [yhahn](https://www.drupal.org/user/264833)
- Yonas Yanfa - [fizk](https://www.drupal.org/u/fizk)
- Christoffer Palm - [NormySan](https://www.drupal.org/u/normysan)

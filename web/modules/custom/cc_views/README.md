# Concrete Connect Views

The Current listing category relationship exposes the taxonomy term supplied as the first contextual argument. It returns at most one default-language term row per article, rather than joining every news category assigned to that article.

All News Block 2 uses this relationship for its hidden term ID and description fields. The existing category intro, field formatters and taxonomy-depth filtering are preserved. Article selection remains controlled by the original contextual filter, including descendant categories. The relationship is LEFT JOINed, so missing metadata never removes articles.

All News also sorts by node ID descending after authored date descending. This makes page boundaries deterministic when articles share a timestamp.

## Apply the listing settings

For an existing installation with `cc_views` enabled, run `drush updatedb` and `drush cache:rebuild`. Update 10001 applies only the All News AJAX flags for Blocks 1 and 2, one-page-at-a-time infinite scrolling, the Block 2 category metadata relationship, the secondary node ID sort, and the module dependency. Other View settings are preserved. The same settings are applied when installing the module if All News already exists.

The active View is stored in the database; this targeted update avoids importing unrelated configuration from a full site export.

## Homepage and News search presentation

Update 10002 syncs the live homepage and News titles, teaser descriptions, homepage H1 block on the grey story background and News Block 3 introduction from `updates/homepage_news_seo.json`. Pages and the reusable heading block are matched by UUID, and the update creates page revisions only when content or layout changes. It retains the existing sections, links, article selection, other Views displays and AJAX settings. It also hides the homepage breadcrumb while preserving other breadcrumb exclusions. Re-running it does not add another homepage heading. Run `drush updatedb` and `drush cache:rebuild` on an existing site; this is a targeted content/configuration update, not a full database or configuration import.

The All News heading uses the category-page white background, accent rule, heading size and Submit News button treatment through scoped rules in the theme responsive stylesheet. The theme style library version changes so visitors refresh cached assets.

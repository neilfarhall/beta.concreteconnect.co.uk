# Concrete Connect Views

The Current listing category relationship exposes the taxonomy term supplied as the first contextual argument. It returns at most one default-language term row per article, rather than joining every news category assigned to that article.

All News Block 2 uses this relationship for its hidden term ID and description fields. The existing category intro, field formatters and taxonomy-depth filtering are preserved. Article selection remains controlled by the original contextual filter, including descendant categories. The relationship is LEFT JOINed, so missing metadata never removes articles.

All News also sorts by node ID descending after authored date descending. This makes page boundaries deterministic when articles share a timestamp.

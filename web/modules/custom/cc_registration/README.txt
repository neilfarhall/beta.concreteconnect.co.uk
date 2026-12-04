Concrete Connect registration

This module provides a check-email confirmation page and a welcome email with a
one-time password setup link. It remembers a requested news/article node against
the new account, so the email can be opened in a separate browser. After a valid
password is saved, the account returns to that article and the stored destination
is removed. Destinations expire after seven days; missing articles fall back to
normal account editing. External destinations and non-article routes are ignored.

The module uses Drupal's existing account creation, one-time login, password
validation, access checks and session handling. It does not change registration
approval, email verification, newsletter subscription or mail transport settings.

The local environment captures email in Mailpit:
https://concreteconnect.ddev.site:8026
No local test messages are delivered to the recipient's real inbox.

Deployment:
- Deploy this module and the two ccradix article-body template changes.
- Enable cc_registration with Drush and rebuild caches.
- Installation configures user.mail and the Symfony Mailer registration policy.
- Keep the module enabled while using that welcome policy: it expands tokens for
  the existing legacy mail builder as well as the native Symfony user builder.
- Production SMTP delivery must be tested separately; local DDEV SMTP overrides
  are intentionally unchanged.

Verified locally on 3 December 2026:
- Registration from a restricted article shows the check-email page.
- A welcome email is captured with no unexpanded tokens and a working reset link.
- Opening that email in a separate session permits setting a password.
- Saving the password returns to the original article with its content unlocked.
- Subsequent login accepts the email address and chosen password.
- The one-time link cannot be used again after the password is saved.
- An external signup destination is ignored; account setup still works.
- Internal non-article routes are rejected as return destinations.

Premium video access:
- Video paragraphs belonging to restricted news/articles are denied to anonymous
  readers, including videos nested inside other paragraphs.
- Logged-in access and public article videos retain their normal access rules.
- Access cache metadata varies by authenticated status and follows article and
  paragraph cache tags, so the restriction survives render caching and updates.

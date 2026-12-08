# Scheduled publication

Scheduled articles must be processed by a dedicated CLI worker. Visitor-triggered
cron can run late and the Paragraph Blocks module can attempt to start a session
after the response has already been sent. The dedicated worker avoids that HTTP
session failure without changing article layouts or paragraph references.

## Local DDEV

`.ddev/config.scheduler.yaml` starts a supervised worker with `ddev start` or
`ddev restart`. It disables only Ultimate Cron's `scheduler_cron` job, then checks
scheduled publication at every minute boundary. Other cron jobs retain their
existing configuration. Local scheduling runs only while DDEV is running.

The setup saves the old job configuration privately in the container's temporary
directory before changing its enabled status. It does not copy beta content or
change article publication dates directly. Due items are handled normally by
Scheduler. Local email continues to use the existing Mailpit configuration.

Check the worker and its last successful run with:

```sh
ddev exec supervisorctl status webextradaemons:cc-scheduler
ddev exec cat /tmp/concreteconnect-scheduler/last-success.txt
```

## Beta or another Linux server

Beta already has a dedicated, locked server cron task running every minute. Keep
that entry when deploying these files; do not install a second scheduler for the
same site. The setup script is safe to repeat on beta without re-enabling its
browser job.

For a new environment, configure a minute-by-minute server cron task using the
site's absolute checkout path, its canonical URL, and the same runtime directory
for every invocation. After backing up the database, disable the browser job:

```sh
php vendor/bin/drush php:script scripts/configure-scheduler.php
```

A server cron entry can invoke the runner as follows (substitute the correct
absolute checkout path and URL for that environment):

```cron
* * * * * /bin/bash /srv/beta.concreteconnect.co.uk/public/scripts/run-scheduler.sh https://beta.concreteconnect.co.uk >> /home/sympl/beta-scheduler.log 2>&1
```

The runner uses `flock` to prevent overlap and records a timestamp only after a
successful Scheduler run. It requires Bash, PHP, `flock`, and GNU `date`, as
provided by DDEV and the beta server. Publication actions remain in Drupal's
Scheduler log; failures go to the worker/server log.

No full configuration import is needed. This change does not install a server
crontab automatically, modify other sites' jobs, or hard-code beta article IDs.

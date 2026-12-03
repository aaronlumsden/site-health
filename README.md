# site-health

A `/health` endpoint for Laravel apps, built on [spatie/laravel-health](https://github.com/spatie/laravel-health). Install it and it picks the checks the app needs from its own config:

| Check | When |
|---|---|
| Database, Cache, Disk, Scheduler | always |
| Queue (a heartbeat job must be processed within 5 minutes) | queue is not `sync` |
| Redis | cache, queue, session or broadcasting uses Redis |
| Horizon | Horizon is installed and the default queue is on Redis |
| Meilisearch | `scout.driver` is `meilisearch` |
| Reverb | the default broadcaster is Reverb |
| Debug mode | `APP_ENV=production` |

## Install

```sh
composer config repositories.site-health vcs https://github.com/aaronlumsden/site-health
composer require aaronlumsden/site-health
```

Set `HEALTH_TOKEN` in `.env`. The scheduler must be running (`schedule:run` every minute): the package schedules `site-health:heartbeat` itself.

## Use

```sh
curl -H "Authorization: Bearer $HEALTH_TOKEN" https://example.com/health
```

```json
{
  "status": "ok",
  "app": "Example",
  "environment": "production",
  "checked_at": "2026-12-03T10:00:00+00:00",
  "checks": [
    { "name": "Database", "label": "Database", "status": "ok", "summary": "Ok", "message": "", "ms": 2 }
  ]
}
```

`status` is `ok`, `warning` or `failed`. The response is 503 when anything failed, 200 otherwise, and 404 without the right token. Results are cached for 20 seconds.

Spatie's own mail notifications and database result store are switched off (the outside monitor alerts), unless the app has published `config/health.php`. Leave checks out with `HEALTH_EXCEPT=Queue,Schedule` in `.env` (names as they appear in the JSON).

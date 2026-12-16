# Slotrunner server

The community server of [Slotrunner](https://store.steampowered.com/app/3722680)'s Fun Pak. Players use it to see each other's
profiles, add friends, read each other's messages in the Losers' Café and recruit each other in Brokie Quest. Mods can keep a few
KB per player on it. Everything else in the game works without it.

Symfony 7.4 (LTS), PHP 8.2+, and PostgreSQL, MySQL/MariaDB or SQLite. MIT licence. Anyone can run one: players type its address in
*Fun Pak → Server settings*, and a mod can name its own in its manifest (`funpak_server`).

## Try it

```
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php -S 127.0.0.1:8000 -t public
```

Then start the game with `--funpak-server=http://127.0.0.1:8000`, or type that address in the server settings. Plain `http` only
works for your own computer: anything else needs `https`.

PHP needs `intl`, `mbstring`, `pdo_sqlite` (or `pdo_pgsql` / `pdo_mysql`).

## Host it

**Next to a Caddy that runs in Docker**: point a domain at the machine, then

```
git clone <this repository> ~/slotrunner-server && cd ~/slotrunner-server
./deploy/deploy.sh funpak.example.com
```

It makes `.env.local` with random secrets, starts the server and its database, and adds the site to your Caddyfile (checked first, and
put back if Caddy refuses it). Run `./deploy/deploy.sh` again to update: it pulls, backs up the database, rebuilds, and goes back to the
previous version if the new one doesn't start.

**With Docker and another proxy**: `cp .env .env.local`, set `APP_SECRET`, `DB_PASSWORD`, `FUNPAK_NAME`, then
`docker compose --env-file .env.local up -d --build`. It listens on `127.0.0.1:8080`: put your usual reverse proxy with HTTPS
in front.

Without: the usual Symfony deployment.

```
composer install --no-dev --optimize-autoloader
# .env.local: APP_ENV=prod, APP_SECRET, DATABASE_URL, FUNPAK_NAME...  (every setting is explained in .env)
php bin/console doctrine:migrations:migrate --no-interaction
```

Point the web server at `public/`, everything going to `index.php`.

- **Behind a proxy, check `TRUSTED_PROXIES`.** Wrong, and every player shares one rate limit, or anyone can pretend to be another address.
- **Add your own words to `config/blocklist.local.txt`.** The default list refuses slurs and the like in English, French and Portuguese, not swearing.
- **Run the cleanup daily**: `php bin/console app:purge`. With Docker it's done for you.
- **Read the reports**: `php bin/console app:reports`.
- Rate limits are kept in `var/cache` on the machine. With several machines, point `framework.cache.app` and `LOCK_DSN` at Redis.

Versions of the libraries are fixed by `composer.lock`. Take security updates once in a while, with PHP 8.2 or newer: `composer update`,
`composer test`, commit, deploy.

## Moderate

| | |
|---|---|
| `app:reports` | what players reported, most reported first, drawings included |
| `app:ban <player> [reason]`, `app:unban <player>` | the player disappears for everybody; their Steam account stays banned |
| `app:reset-profile <player>` | new name, no bio, default picture |
| `app:message <message> --hide` / `--restore` | one café message |
| `app:dismiss <id>` | nothing wrong, close the reports |

A message reported by 3 different players hides by itself until you decide. Profiles never do, so a group can't make somebody vanish.

With Docker: `docker compose --env-file .env.local exec funpak php bin/console app:reports`.

There's no admin page on purpose: nothing to log into, nothing to break into.

## More

- [docs/API.md](docs/API.md): every route, for other clients
- [docs/SECURITY.md](docs/SECURITY.md): what's checked, what's stored, what isn't protected
- [docs/MODS.md](docs/MODS.md): storage for mods, and its limits

Tests: `composer test` (SQLite), or with `DATABASE_URL` set to an empty database of your choice. **They erase it.**

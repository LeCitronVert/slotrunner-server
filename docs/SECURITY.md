# Security

## The rule

Everything a player sends is hostile until checked, and the game checks again what the server sends, because the server may be
somebody else's. Neither side ever runs, loads or displays anything but plain text, numbers and 16-colour drawings.

## What comes in

- **Only known fields, of the right type and size** (`src/Input`). 32 KB per request, JSON only.
- **Text** (`TextPolicy`): control and invisible characters removed (right-to-left overrides, zero-width...), 3 accents per letter at
  most, web and e-mail addresses refused, then the word list, seeing through accents, l33t, s.p.a.c.i.n.g and repeeeats.
- **No files.** A picture is a name from a list, or 1024 digits. Nothing to decode, host or scan.
- **Queries** are all parameterised, `%` and `_` in searches included.
- **Mod data** is parsed, limited in depth and size, written again as compact JSON, and never read by the server.

## Limits

In `config/packages/framework.yaml`: per address (a whole /64 in IPv6), per player, and per mod. Creating accounts, sending messages,
searching and wrong tokens have their own. Storage: see [MODS.md](MODS.md).

## Accounts

No e-mail, no password. A token of 256 random bits, of which the database only has the hash: a stolen database doesn't log in as
anyone. The price: whoever loses their save loses the account.

## What's stored

The profile, friends, messages (90 days), mod data, reports, the day of the last visit, and the Steam ID of those who linked Steam. No IP
address in the database; rate limits keep a hash of it in the cache while they last. Your web server's own log is up to you. Accounts
unused for 18 months are deleted, and players can delete theirs, with all of the above, from the game.

If you run a public server in the EU, you're the data controller: say who you are and how to reach you (`FUNPAK_MOTD` has room for a link).

## What isn't protected

- **Losses and stats are declarations.** The game runs on the player's computer: anyone can send any number. Fine for showing off, not
  for rewards or a serious leaderboard.
- **Drawings can't be filtered.** 32x32 pixels are enough for something nasty: hence reports, `app:reset-profile` and bans.
- **A ban is easy to dodge without Steam**: new accounts are free, 5 an hour per address. Linking Steam carries the ban over.
- **Word lists miss things**, and always will.
- **Floods** bigger than one machine are for what's in front of it (your host, a CDN).

Found something? Please write to the maintainer privately before opening an issue.

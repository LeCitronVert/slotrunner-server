# API, version 1

`https://your.server/api/v1/...`, JSON both ways, `Authorization: Bearer <token>` except where noted. Bodies are at most 32 KB.
Errors are `{"error": "<code>"}`.

| Route | |
|---|---|
| `GET info` | no token. `{name, motd, api, steam_login}` |
| `POST players` | no token. New account: `{player_id, friend_code, token}`. The token is shown once |
| `GET me` | own card, plus `friend_code` and `steam` |
| `PUT me/profile` | `{name, bio, avatar, favourite_game, hated_game, losses, stats}` → the card as saved |
| `DELETE me` | deletes the account and everything that came with it |
| `PUT me/steam` | `{ticket}` (hex, `GetAuthTicketForWebApi("slotrunner-funpak")`) |
| `GET players?search=` | names starting with it (2 letters or more), 20 at most → `{players}` |
| `GET players/random?count=` | 1 to 10 → `{players}` |
| `GET players/{id}` | a card |
| `GET friends` → `{players}`, `PUT friends/{friend code or player id}` → card, `DELETE friends/{id}` | one way: adding somebody doesn't tell them. 200 at most |
| `POST friends/steam` | `{ids}` → those who play here, if they linked Steam too. The list isn't kept |
| `POST messages` | `{text}`, 140 characters |
| `GET messages/random` | `{id, text, author}`, never the same twice, or 204 |
| `POST reports` | `{kind: player\|message, id, reason: hate\|sexual\|spam\|other}` |
| `GET`, `PUT`, `DELETE mods/{mod}/data/{key}` | `{value}`, the player's own |
| `GET mods/{mod}/shared/{key}` | the 20 latest of the others: `{values: [{player, value}]}` |

A card: `{id, name, bio, avatar, favourite_game, hated_game, losses, stats}`.

- `name`: 24 characters. `bio`: 180. Cleaned by the server: use what it answers.
- `avatar`: `icon:{name}` or `draw:{1024 hex digits}`, 32x32 in the game's 16 colours.
- games: `slots`, `blackjack`... or `ws:{Workshop item id}:{game id}`, or empty.
- `losses`, `stats`: whatever the game sent. **Not proof of anything.**

Codes: `unauthorized`, `banned`, `registration_closed`, `too_many_requests` (see `Retry-After`), `invalid`, `text_rejected`,
`too_large`, `json_expected`, `not_found`, `unknown_friend_code`, `own_friend_code`, `quota_exceeded`, `mod_refused`,
`steam_unavailable`, `steam_refused`, `server_error`.

New fields and codes may appear in version 1: ignore those you don't know.

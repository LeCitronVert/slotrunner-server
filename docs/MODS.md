# Data of mods

A mod stores small values under its own id, through the game (`FunPakOnline`, see the mod SDK). The game asks the player before the
first use, and mods never see the token or talk to the server themselves.

| By default | |
|---|---|
| Values per player | 16 |
| Size of a value | 4 KB of JSON, 8 levels deep |
| One player, all mods together | 1 MB |
| One mod, all players together | 20 MB |
| Writes | 20 at once, then one every 5 seconds per player; 1200 a minute per mod |

Change them, or give a mod more, in `config/mods.yaml`. `MOD_DATA` in `.env`: `open` takes any mod, `list` only those of that file,
`off` none.

Players only write their own values, so a mod id needs no proof of ownership: at worst, somebody stores junk *as themselves*. What it
means for the mod: **values in `shared` come from strangers**. Check types, ranges and lengths like the server does with yours, and don't
show text from them (it doesn't go through the word list).

A mod that needs more (matchmaking, real-time, big data) should have its own server: put a fork of this one at the address in the
mod's `funpak_server`.

# gameData v2: file format and emitter behaviour

Contract between the gameData generator (LEDSpicer-Tools#4) and the LEDSpicer emitter, checked against LEDSpicer `development` commit 95b5658 (#144, merged 2026-12-07). Every edge case below was run through the merged emitter. Where this file and the ticket drafts disagree, this file wins.

## Key facts

- The emitter does NOT require every entry to have controls or buttons. Entries with no buttons, no controllers, or no `c` at all are valid in v2 and produce output. Do not drop them for emitter reasons. Which sets to keep is a filter choice only.
- The "at least one control" rule ("Missing control section") exists only in the v1 reader.
- A lookup failure is never fatal. The emitter logs it and tries the next `dataSource` entry.

## Line and lookup rules

The emitter reads the file line by line and matches fixed text prefixes at column 0. It parses only the matched lines as XML (tinyxml2), one line at a time. There is no root element.

| Rule | Detail |
| --- | --- |
| One element per line | Every `GD`, `L`, `M`, `K` element sits on a single line. |
| No leading whitespace | ` <M n="x"` is never found. |
| Fixed first attribute | `GD` starts `<GD v="2"`, `L` starts `<L id="`, `M` starts `<M n="`, `K` starts `<K n="`. `<M ps="1" n="x"` is never found. |
| Exact name | The match includes the closing quote, so `pacman` never matches `pacmanf`. |
| First match wins | Names must be unique across `M` and `K`. |
| Version detection | Line 1 starting with `<GD` means v2. It must start `<GD v="2"`, and any other version is rejected. No `<GD` on line 1 means v1. |
| `L` before use | `L` lines are collected while scanning, and the scan stops at the matched set. Put all `L` lines right after `GD`. |
| Clone parent | A `K` belongs to the last `M` line above it. A `K` before any `M` is an error. |
| Other lines | Ignored. |
| Line endings | LF recommended. CRLF works. |

## Format

```xml
<GD v="2" mame="0.264"/>
<L id="1"><C t="joy" w="4"/></L>
<L id="2"><C t="joy" w="8"/></L>
<L id="3"><C t="dial"/></L>
<L id="4"><C t="only_buttons"/></L>
<M n="puckman" ps="2" cs="2" c="1,1" cab="IN1:128:128"/>
<K n="pacman"/>
<K n="puckmanb" cs="1"/>
<M n="sfx" ps="3" cs="1" c="2,,3" b="6,0,2"/>
<K n="sfxc" b="4"/>
<M n="pacland" ps="2" cs="2" c="4,4" b="3"/>
```

| Element | Attribute | Required | Emitter use |
| --- | --- | --- | --- |
| GD | v | yes, first, "2" | Format version. |
| GD | mame | no | Ignored (provenance). |
| L | id | yes, first | Any text without quotes, unique. Referenced from `c`. |
| C (in L) | t | yes | Control type (mapping below). |
| C (in L) | w, w2, w3 | no | Ways, passed through verbatim. |
| M | n | yes, first | Set name. |
| M | ps | yes | Players. Missing = error. `0` = no player data. |
| M | cs | no | Coins. Missing = `0`. |
| M | c | no | Comma list of L ids. Position i = player i+1. An empty slot = that player has no controls. |
| M | b | no | Buttons. One value = every player with a `c` slot. A list = per position, same length as `c`. |
| M | cab | no | Ignored for now. |
| K | n | yes, first | Clone name. |
| K | any other | no | Overrides the parent M value. Everything not on the K is inherited (`c`, `b`, `cs`, `ps`, `cab`). |

Control type mapping (`t`):

| t | Emitted controller |
| --- | --- |
| joy, stick, doublejoy, triplejoy, anything unknown | JOYSTICK (`stick` also adds the ways value `analog`) |
| doublejoy + w2, triplejoy + w2 w3 | one extra JOYSTICK per extra ways value |
| mouse, lightgun, trackball, dial, paddle, pedal, positional | MOUSE, LIGHTGUN, TRACKBALL, DIAL, PADDLE, PEDAL, POSITIONAL |
| only_buttons | none (the player gets buttons only) |

Do not put `b` or `p` on a `C` inside an `L`. `p` is ignored, and `b` would override the set's `b` for that player.

## Play and start modes (not read by the emitter yet)

Two optional `M`/`K` attributes describe how the game is played, so the emitter and the input class know which controls are live before MAME runs.

| Attribute | Values | Meaning |
| --- | --- | --- |
| `pm` (play mode) | `sim` | Players play at the same time, each on their own controls. |
| | `alt` | Players take turns, each on their own controls (P2 plays on P2's controls). |
| | `shared` | Players take turns on player 1's controls on an upright cabinet (Pac-Man); on a cocktail table it plays as `alt`, so the input class applies it only while the plugin reports an upright cabinet. |
| `sm` (start mode) | `player` | One start button per player: STARTn starts or joins player n. |
| | `count` | STARTn starts an n-player game (Pac-Man, Mario Bros.). |
| | `none` | No start button: the coin starts the game. |

Missing `pm` means unknown: today's behaviour, every player's controls are live. Missing `sm` follows `pm`: `count` for `alt` and `shared`, `player` otherwise. A `K` overrides both like any other attribute.

```xml
<M n="puckman" ps="2" cs="2" c="2,2" pm="shared"/>
<M n="mario" ps="2" cs="2" c="3,3" b="1" pm="sim" sm="count"/>
<M n="gunfight" ps="2" cs="1" c="15,15" b="1" pm="sim" sm="none"/>
```

Sources, in order (later wins):

| Fact | Source |
| --- | --- |
| `sim` / `alt` | nplayers.ini (`2P sim`, `2P alt`), read from MAME's category folder next to catver.ini. A set without an entry takes its parent's. Mixed entries (`4P alt / 2P sim`) give none. |
| `shared`, `sm` | Overrides (`pm=`, `sm=`), by driver, parent or `=<set>`. Nothing else tells `shared` from `alt`: MAME flags Pac-Man's and Wonder Boy in Monster Land's player 2 controls alike as cocktail-only, yet Wonder Boy reads them on an upright cabinet too. |

## How the emitter builds a game

1. Tries each `dataSource` in order until one returns a record with players other than `0`.
2. With a v2 file, it finds `<M n="rom"` or `<K n="rom"`. For a `K`, it takes the parent `M`'s attributes, applies the `K`'s on top, and remembers the parent name.
3. For each non-empty position i in `c`, it creates player i+1, sets its buttons from `b`, and adds each `C` of the referenced `L` in order.
4. If colors are on (craft mode), it reads `[rom]` from colors.ini. When that section is missing and a parent is known, it reads `[parent]` instead.
5. It sends the profile to the daemon.

Output per player p: `Pp_<CONTROLLER><n>` (numbered per type), `Pp_<CONTROLLER><n>_<w>WAYS` when that controller has ways, and `Pp_BUTTON1..b`. It always sends the groups `PLAYER1..PLAYERps`, `<cs>_COINS` and `<ps>_PLAYERS`.

## Edge cases (all run through the merged emitter)

| Entry | Output | Valid? |
| --- | --- | --- |
| No `b` | controllers + groups | yes |
| Buttons only (`only_buttons` L, `b="3"`) | P1_BUTTON1..3 + groups | yes |
| Empty layout `<L id="2"/>`, `b="3"` | P1_BUTTON1..3 + groups | yes |
| No `c` at all (`ps="2" cs="1"`) | groups only: PLAYER1, PLAYER2, 1_COINS, 2_PLAYERS | yes |
| No `cs` | 0_COINS | yes |
| `c` gap (`c="2,,3"`) | players 1 and 3 only | yes |
| `c` longer than `ps` | extra players without a PLAYERn group | avoid |
| `ps="0"` | treated as no data | avoid |
| Missing `ps` | error, next source | no |
| Unknown L id in `c` | error "Unknown layout", next source | no |
| `b` list length ≠ `c` length | error "Invalid buttons list", next source | no |
| Leading space, or `n` not first | set not found | no |
| C without ways before a C with ways | ways land on the wrong controller (`P1_DIAL1_8WAYS`) | no |

Ways are paired with controllers by index: the i-th ways value belongs to the i-th controller of that player. `doublejoy` and `triplejoy` stay aligned because each extra ways value adds its own JOYSTICK. A `stick` with `w` gives two ways values for one controller.

## Generator checklist

- Line 1 is `<GD v="2" mame="…"/>`.
- All `L` lines come right after `GD`, before any `M`.
- One element per line, no leading whitespace, `id` / `n` written first.
- Every name appears once across `M` and `K`.
- Every `K` sits under its real MAME parent `M`. The emitter uses the parent name for the colors.ini fallback.
- Every `M` has `ps` ≥ 1.
- Every non-empty `c` id exists as an `L`.
- `c` length ≤ `ps`.
- `b` is absent, one value, or a list with the same length as `c`.
- Inside an `L`, controls that carry ways come first and controls without ways after.
- Joysticks are written as one `joy` per stick: `doublejoy` and `triplejoy` become 2 and 3 `joy`, `stick` becomes `<C t="joy" w="analog"/>`. The emitter output is the same, and `w2`/`w3` are never needed.
- `C` elements carry only `t` and `w`, and `w` only on `joy`.
- A button-only player gets an `L` with `<C t="only_buttons"/>` (or an empty `L`). It is never dropped for having no controller.
- A set with no buttons simply has no `b`. It is never dropped for that.

## v1 (read only)

The generator no longer writes v1. The emitter still reads it: one `<M n="…">…</M>` per line, with `C` children carrying `t`, `p` (default 1), `b` (last per player wins) and `w w2 w3`. It requires `ps` and at least one `C`. v1 has no clones.

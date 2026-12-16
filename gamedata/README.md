# gamedata

Generates the gameData v2 file LEDSpicer's emitter reads: players, coins, controls and buttons of every
arcade game in MAME. It streams MAME's `-listxml`, keeps arcade games only, and writes one line per set,
clones as differences from their parent. The file is MAME-version agnostic.

- Format contract with the emitter: [gamedata-v2-spec.md](gamedata-v2-spec.md).
- How each set is converted: [listxml-to-v2-guide.md](listxml-to-v2-guide.md).

## Requirements

- PHP ≥ 8.1 CLI with the XMLReader and DOM extensions.
- A MAME binary, or a saved `mame -listxml` for MAME builds that cannot list.
- catver.ini from [progettosnaps](https://www.progettosnaps.net/catver/) for the same MAME release, in a directory
  of MAME's `categorypath`; with `--listxml`, given by `--catver`.
- Optional: nplayers.ini from [nplayers.arcadebelgium.be](https://nplayers.arcadebelgium.be), found like catver.ini;
  with `--listxml`, given by `--nplayers`. It gives each set its play mode (`pm`); without it no set has one.

## Usage

```bash
./generate.php --mame mame
./generate.php --listxml mame0264.xml --catver catver.ini --nplayers nplayers.ini --out gameData.xml
```

It writes `gameData.xml` and `gameData-report.tsv` (set, reason, detail): every excluded set with its reason,
and the kept sets to review. A catver.ini for another MAME release gives a warning: sets it does not know are
excluded as `no_category`. The run fails, writing no gameData file, when a self-check finds a line the
emitter would reject or misread.

## Filter

A set is excluded, first matching reason:

| Reason | |
|---|---|
| `ignored` | Listed in `config/ignore.txt` (detail: its cause). |
| `bios`, `device`, `mechanical`, `not_runnable` | From -listxml. |
| `no_players` | 0 players. |
| `control` | A keypad, mahjong, hanafuda or gambling control (detail: the type). A keyboard is ignored, as a control LEDSpicer cannot light. |
| `control_gap` | A player without controls before one with them (detail: the player), a broken MAME driver. A set with controls for fewer players than it has (alternating play) is kept. |
| `no_input` | No control other than buttons alone, and no buttons. |
| `no_category` | Not in catver.ini; a clone takes its parent's category first. |
| `category` | A category in `config/categories.txt` (detail: the category). |

Kept sets to review: `unknown_control` (a control type the tool does not know, written as a joystick) and
`buttons_differ` (a player's controls report different button counts; the highest is written).

## Config

| File | |
|---|---|
| `config/categories.txt` | Excluded catver categories; each covers its subcategories. |
| `config/ignore.txt` | `<set or driver.cpp> <cause>`: sets the filter keeps that are not arcade games. |
| `config/overrides.txt` | `<set or driver.cpp> name=value ...`: reviewed values for MAME data bugs (`ps`, `cs`, `c`, `b`), play and start modes nplayers.ini cannot give (`pm=shared`, `sm`), and `arcade=yes` to keep a set whatever its category. |

Clones follow their parent, `=<set>` names that set only, and a key may end in `@<MAME version>`, as in the other tools.

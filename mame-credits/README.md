# mame-credits

Offline discovery of the data a MAME plugin needs to report coins, credits and game starts to LEDSpicer.
For each set it runs MAME headless, inserts coins, presses start inputs and compares RAM, then records:

- Credit counter location (CPU, address space, address), size and encoding (binary, BCD, decimal digits).
- Coinage (N coins for M credits, also with unequal steps such as 2 coins for 3 credits), shared or per-player credits.
- How the game starts: a start input per player and its credit cost, a start timer, or at the price.
- Free play availability and default, launch DIP switches, suspected coin lockout.

All data comes from the tool's own discovery; behaviour it cannot measure is added from reviewed overrides.

> Status: in development.

## Requirements

- Linux.
- MAME ≥ 0.227 and its ROM set (with CHDs where needed).
- PHP ≥ 8.1 CLI with the XMLReader, DOM and pcntl extensions.

## Usage

```bash
./discover.php --help
```

The tool runs the first `mame` on `PATH` and takes only the rompath (and for `--plugin-test` the pluginspath) from MAME's configuration
(`mame.ini` in the current directory or MAME's ini path); each run uses fresh temporary NVRAM/CFG
directories and ignores the user's other settings and plugins. Results go to the current directory,
or to `--data DIR`.

Games that need a first-boot setup (calibration, settings) start from a seed: the set's NVRAM folder saved
right after that setup by hand, with no coins, in `seeds/nvram/<set>/` under the data directory, and its
`cfg/<set>.cfg` in `seeds/cfg/` when the setup changed DIP switches or jumpers (G-NET: JP1 off after the
flash). Each run starts from a copy of them.

| Step | Command | |
|---|---|---|
| Discover | `discover.php` | Every set with coins, or `--sets a,b` / `--sets @file`. Resumable: interrupt and run again to continue |
| Retry | `discover.php --retry-errors` | Sets that ended in error, e.g. after adding ROMs or CHDs |
| Rerun | `discover.php --force --sets ...` | Sets that already have a result |
| Verify | `discover.php --verify` | A second run on fresh directories confirms each success at its location |
| Data file | `discover.php --dat` | Writes `credits.dat` from the verified successes, with the `game=` byte of `playing.tsv` successes |
| Playing | `discover.php --playing` | Finds the play/attract byte of verified successes into `playing.tsv`; `--force` and `--retry-errors` as above |
| Plugin test | `discover.php --plugin-test` | Tests the coinop plugin on the sets of its `credits.dat` into `plugin-tests.tsv`; sets tested by hand or passed are kept unless `--force`, failed ones run again |

Arguments after `--` are passed to MAME.

## How discovery works

One MAME run per set (`lua/discover.lua`, with the pattern search in `lua/search.lua`):

1. Preferred settings first (`prefer` in `lua/patterns.lua`, and a set's `dip=` tuning): Midway's Coinage Source
   goes to Dipswitch, as its CMOS mode complains at boot (mk, mk2). A set's `dip=` replaces a preferred setting on
   the same switch. The settings are stored as `requires`, and the plugin warns when the live ones differ.
   Then the widest paid machine (`src/MaxShape.php`): every shape DIP (`common/src/ShapeDip.php`, mapped by
   `gamedata/config/shapes.txt`) at its setting with the most players, then coin slots, the layout kept (gijoe,
   rungun: 2 to 4 players). Not stored as `requires`: the counters do not depend on it, a smaller cabinet is trimmed
   at publish. A `shape_fallback` result stores its factory settings of those switches, so the plugin warns on the
   widest machine.
   Then the coinage switches at 1 coin 1 credit, the profiling base, the default setting when several are named so.
   Not stored as `requires`: the plugin reads the credits the game counts, whatever its pricing.
   Then free play switches are turned off; a game with no paid setting ends as `freeplay_only`.
2. **Hints** first: the set's own previous result, the parent, the BIOS family once 3 parents agree, then
   the set and its parent in the `--hints` file. A hint is confirmed by coins the way the search confirms a
   counter; a confirmed hint replaces the search.
3. **Search**: coins go in while every readable byte is compared; a byte that steps with the coins
   (1 or more credits per pattern of coins, steps differing by 1 at most) and holds through idle windows
   is a counter. Regions, most plausible first: the main CPU's RAM (`:maincpu`, else the first CPU with a
   program space), RAM devices, other CPUs, memory shares no CPU maps, then battery backed save state arrays a
   driver keeps outside every map (name holding `cmos` or `nvram`, words of any size, `space=item:<name>`,
   smashtv's `m_cmos_ram`). Williams/Midway sound boards (`:cvsd`,
   `:adpcm`, `:narcsnd`, `:dcs`) are not searched: their CPUs latch sound commands that step with the coin sound.
   A byte reading as an ASCII digit is on-screen credit text, left out here.
4. **Second search**, only when the first finds nothing: coin lockout off, and byte arrays of devices
   without an address space too (chip RAM such as Konami tilemap chips, `space=item:<name>`, up to 64 KB).
   Searched earlier, their timers and sound registers stepped like credits and took over sets the first
   search solves.
5. **Start**: player 1's start input, then its buttons 1 to 8, then its pedal, in up to 3 rounds; the
   counter must lose credits. Counters that rise on a press are dropped and the search runs once more
   without them. A game that starts by itself is started again from a reset, coin then Start at once.
   A button that spends after Start may answer Start's menu (pspikes: players, fax: category then level):
   from two resets, the round's presses without Start spending nothing and with Start spending make Start
   the start input. No start spending: from a reset, a first coin adding no credit and a second adding one
   is a coin joining its player, `profile=coin` (footchmp's 4 slots).
6. **Second player**: shared credits, or its own counter fed by its own coin slot, then its start input.
7. A set with no reaction, no credit spent or no start runs once more after a **power cycle** (the NVRAM the
   first run saved, booting without coins first); still deaf, it is `needs_setup`.
8. **Text**, the last resort, on the power cycled run when no counter took a start (not after a start that spent
   nothing): from a reset, the search once more with on-screen credit text, sorted after every other counter. Once
   the game started, more coins find the label's next cell, the nearest two-cell reading that gains what each coin
   adds, past 9 credits (`text/<step>`, 2 cells `step` bytes apart, negative right to left; `text` when it never
   passes 9). It costs a search on top of the power cycle: a text-only set may need a longer `seconds=` tuning.

Verify runs check a success's own location only, on fresh directories.

## How the playing pass works

One MAME run per verified success (`lua/playing.lua`), two games long, finds the byte that tells a game being
played from attract mode:

1. Boot (60 s, or the set's `boot` tuning), then 2 minutes of attract samples: bytes that move there are out.
2. Player 1's game: the coins its start costs on COIN1, then the first of its start inputs (profile `coin`: the
   coin alone). Bytes holding another still value from 12 to 26 s after the coin are candidates.
3. The game is left alone until it ends: a candidate back at its attract value stays a candidate; the game is over
   90 s after the last one came back, or after 12 minutes.
4. A second game confirms: the returned candidates leave attract again and come back, within 30 s of the
   first game's end.
5. The pick: main CPU first, then outside display memory (`videoram`, `gfxram` ...), then values up to `0x0f`,
   then the lowest address.

| Status:reason | Meaning |
|---|---|
| `success` | `idle` and `playing` values at the location; `ended`: seconds from the coin to each game's end. |
| `found:no_candidates` | No byte held still in attract and changed for play. |
| `found:no_end` | No candidate came back within 12 minutes: the game did not end by itself. |
| `found:unconfirmed` | The second game did not repeat the first. |
| `found:unsteady` | The candidates came back, but the two games ended more than 30 s apart. |

## How the plugin test works

`--plugin-test` does what the Tools UI's Plugin test asks a person to do, with MAME's own coinop plugin (the first
plugins path holding `coinop`, its `credits.dat` is the data under test). `lua/tester.lua` connects to the plugin
as its client on a port of the run's own and logs every line it sends. Every run starts from a copy of the set's
Deployment files, MAME's own `nvram_directory/<set>` and `cfg_directory/<set>.cfg` (the cabinet's setup, from the
Tools UI's Machines page), which stay untouched. A set not deployed yet that the profiler power cycled
(`power_cycle=yes` in its results) boots once by itself first, and its runs start from the NVRAM that boot saved.

1. Boot (20 s, or the set's `boot` tuning), then until no `credits` line came for 3 s.
2. Each coin slot of the header in turn, coined until the credits change (12 coins at most).
3. Player 1's price bought on its slot (its own, else the shared slot in its position, else the first), then its
   start input, pressed again every 2.5 s (8 presses at most) until the game starts: a press may open a menu.
4. Profile `pool`: one coin on player 1's slot during play (5 s after the start).
5. Every other player of the header from a power up of its own: a game in play takes no other start in many games,
   and a soft reset does not always end it (robby). Each run starts from a fresh copy.
6. Profile `press_timer`: one more run buys player 1's start and waits for the game to start by itself (60 s, or the
   set's `timer` tuning).

`PluginJudge` turns the lines into the Plugin test page's rows and outcome codes, checked against the dat entry and
the machine (coin slots from `-listxml`; players from a players DIP when there is one, else the start inputs or
`-listxml`; a coin slot only has to credit something, the cabinet's pricing is its own); a test replaces the set's
last one as `by=auto`. A pool game whose player 1 never started has no `pool` row. Credits that change at boot pass
with a note when they settle to 0 (self tests write patterns like 85 = 0x55 first). A failed set with a seed but no
Deployment files says `not deployed` first. A failed set keeps its evidence in `plugin-tests/<set>/`: the events,
MAME's output and a screen per step. A run that ends in error (`no_plugin`, `no_header`, MAME errors, `timeout`)
records no test and keeps its evidence.

## Results

| Status:reason | Meaning |
|---|---|
| `success` | Counter found and a start spent credits. `verified` says whether a verify run confirmed it. |
| `success:override` | Found, completed from `overrides.txt`. |
| `success:partial` | A time limit ended the run: the players proven before it. |
| `success:fewer_players` | No players DIP, fewer players proven than listxml has: a players setting in NVRAM may need a seed. |
| `success:shape_fallback` | The widest machine failed (no_spend, no_start, coinage_mismatch, implausible); profiled at the factory shape. The wide mode needs research (footchmp's 4 slots: the coin joins the player). |
| `success:fewer_than_dip` | Fewer players proven than the players DIP boots: the extra players start another way, research. |
| `found:coinage_mismatch` | Every coinage switch set to 1 coin 1 credit, yet player 1's slot read otherwise: the counter is misread. A counter stepping N a credit whose start costs N passes. |
| `found:no_spend` | Counter found, no input spent a credit: missed start, coins buying time, or a start by coin. |
| `found:no_start` | Counter found, but presses only changed bytes that follow the inputs. |
| `found:no_reaction` | Nothing stepped with the coins. |
| `found:needs_setup` | No reaction after a power cycle either: a first-boot setup (seed needed) or broken. |
| `found:implausible` | The second coin slot added more credits than a credit counter takes. |
| `found:freeplay_only`, `found:no_coin_field` | Nothing to discover. |
| `error:timeout` | The emulated (`--seconds`) or wall clock (`--timeout`) limit ended the run. |
| `error:script` | discover.lua failed; the traceback is in the set's log. |
| `error:missing_files`, `error:fatal`, `error:exit_N` | MAME failed: ROMs missing, a fatal error, a crash. |

## Several MAME versions

Results are kept per MAME version, named from the binary's version, and a run reads only its own version's.
To move to another version:

- Build or install it separately, with its own working directory holding a `mame.ini` with its rompath and a
  `PATH` entry (e.g. a `bin/mame` link) for its binary.
- Run it with `--hints <data>/results/mame_<old>/results.tsv`: the old version's locations are tried before
  searching, re-checked, never copied. Rows that failed verify are no hints.
- `config/` lines with a version constraint apply to the matching versions only.

## Configuration

Per-set knowledge lives in `config/`, keyed by set, parent or driver source file, the most specific winning;
sets not listed use the defaults. A parent's name covers its clones, `=<set>` that set alone (TMNT's 4 player sets,
not its 2 player clones). A key may carry a MAME version constraint (`konami/ksys573.cpp@<0.270`):

| File | Purpose |
|---|---|
| `ignore.txt` | Sets not worth discovering, each with its cause: fruit, gambling, medal, mechanical and non-arcade machines, games that are broken on a MAME version, and uncommon ones (no start input, odd counters). Users can still profile those by hand. |
| `tuning.txt` | Run settings for sets needing other than the defaults (slow CD/HDD systems, boot behaviour, no DRC). |
| `overrides.txt` | Reviewed behaviour discovery cannot measure (`profile=coin`, `extend`, `pool`; inputs, counters), applied over the result. |

Your own lines go in the same files under `<data>/config/`, read after the repository's: for the same key your
values win, even over a repository line with a version constraint. They add to the repository's rules; they
cannot remove one.

## Output

| File | Content |
|---|---|
| `results/mame_<version>/results.tsv` | One line per set: status, reason and discovered data; `needs_setup` sets wait for a first-boot setup (calibration, settings) or do not work. |
| `results/mame_<version>/playing.tsv` | One line per set from `--playing`: the play/attract byte. |
| `results/mame_<version>/plugin-tests.tsv` | One line per set: its last plugin test, by hand (Tools UI) or auto (`--plugin-test`). |
| `results/mame_<version>/plugin-tests/<set>/` | Events, MAME output and screens of a failed or errored `--plugin-test` set. |
| `results/mame_<version>/credits.dat` | Verified entries only, consumed by the MAME plugin. |
| `results/mame_<version>/logs/<set>.log` | MAME output of sets that ended in error (`<set>.playing.log` for `--playing`). |
| `cache/mame_<version>/` | `listxml.xml.gz` (the `-listxml` dump) and the tables one pass over it builds: `index.tsv`, `shapes.tsv`, `coinage.tsv`, `titles.tsv`. Rebuilt together when one is missing, older than the binary or has other columns. |

## Known issues

Kept for future research; none of them is marked preliminary by MAME.

| Sets | Issue |
|---|---|
| 11beat, doncdoon, mayjin3, starsldr, vivdolls | MAME fatal error on 0.264 and 0.289 |
| killbld100, roadburn, roadburn1 | MAME crashes (exit -1) on 0.264 and 0.289, also with `-nodrc` |
| backfire, backfirea | MAME fatal error on 0.289 only |
| cninjabl2, stoneage, mausuke | MAME crashes on 0.289 (segfault at boot), fine on 0.264: ignored `@0.289` |
| spuzbobl | Missing files on 0.264 (BIOS) |
| todruaga, digdug2 | Credits live inside the Namco 56xx/58xx I/O chip, which registers no save state: unreadable from Lua. Doable with a MAME patch registering namcoio's state with `save_item`. Ignored. |
| kchamp | The first credit is taken at coin-in (counter = credits - 1), no counter step to confirm. Ignored. |
| relief | 2 credits to play, 1 to continue, and continues on its own; counts half credits. Ignored. |
| rdft, seibuspi family | First boot updates the sound flash for about 6 emulated minutes: needs a seed made after the update. |
| CPS3 | Needs the CD copied to its flash on first boot: seeded. |
| suratk | The search times out; longer runs find a worse counter. |

## Plugin

[PLUGIN_NOTES.md](PLUGIN_NOTES.md) lists what the runtime MAME plugin must handle, from what discovery found.

## License

MIT, see [LICENSE](../LICENSE).

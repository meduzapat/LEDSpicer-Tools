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

The tool runs the first `mame` on `PATH` and takes only the rompath from MAME's configuration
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
| Data file | `discover.php --dat` | Writes `credits.dat` from the verified successes |

Arguments after `--` are passed to MAME.

## How discovery works

One MAME run per set (`lua/discover.lua`, with the pattern search in `lua/search.lua`):

1. Free play switches are turned off; a game with no paid setting ends as `freeplay_only`.
2. **Hints** first: known locations from other MAME versions, the parent, or the BIOS family once
   3 parents agree. A hint is confirmed by coins the way the search confirms a counter; a confirmed hint
   replaces the search.
3. **Search**: coins go in while every readable byte is compared; a byte that steps with the coins
   (1 or more credits per pattern of coins, steps differing by 1 at most) and holds through idle windows
   is a counter. Regions, most plausible first: the main CPU's RAM (`:maincpu`, else the first CPU with a
   program space), RAM devices, other CPUs, memory shares no CPU maps.
4. **Second search**, only when the first finds nothing: coin lockout off, and byte arrays of devices
   without an address space too (chip RAM such as Konami tilemap chips, `space=item:<name>`, up to 64 KB).
   Searched earlier, their timers and sound registers stepped like credits and took over sets the first
   search solves.
5. **Start**: player 1's start input, then its buttons 1 to 8, then its pedal, in up to 3 rounds; the
   counter must lose credits. Counters that rise on a press are dropped and the search runs once more
   without them. A game that starts by itself is started again from a reset, coin then Start at once.
6. **Second player**: shared credits, or its own counter fed by its own coin slot, then its start input.
7. A set with no reaction, no credit spent or no start runs once more after a **power cycle** (the NVRAM the
   first run saved, booting without coins first); still deaf, it is `needs_setup`.

Verify runs check a success's own location only, on fresh directories.

## Results

| Status:reason | Meaning |
|---|---|
| `success` | Counter found and a start spent credits. `verified` says whether a verify run confirmed it. |
| `success:override` | Found, completed from `overrides.txt`. |
| `success:partial` | A time limit ended the run: the players proven before it. |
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

Results are kept per MAME version, named from the binary's version, so versions never overwrite each other.
To work with several versions:

- Build or install each version separately, and give each its own working directory holding a `mame.ini`
  with that version's rompath and a `PATH` entry (e.g. a `bin/mame` link) for that version's binary.
- Run the tool from the version's working directory, with the same `--data DIR` for all versions.
- A run uses the other versions' **verified** results as hints, re-checked, never copied: verify one
  version before running the next, and the next mostly confirms known locations instead of searching.
- `config/` lines with a version constraint apply to the matching versions only.
- Run one version at a time; parallel runs share the CPU.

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
| `results/mame_<version>/credits.dat` | Verified entries only, consumed by the MAME plugin. |
| `results/mame_<version>/logs/<set>.log` | MAME output of sets that ended in error. |
| `cache/mame_<version>/index.tsv` | Systems from `mame -listxml`, built once per version. |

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
| smashtv, trog | Credits in CMOS (Williams Y-unit); the mapped bytes are TMS34010 bit-address mirrors Start never drops. |
| suratk | The search times out; longer runs find a worse counter. |

## Plugin

[PLUGIN_NOTES.md](PLUGIN_NOTES.md) lists what the runtime MAME plugin must handle, from what discovery found.

## License

MIT, see [LICENSE](../LICENSE).

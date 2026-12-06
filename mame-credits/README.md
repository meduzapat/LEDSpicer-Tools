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
right after that setup by hand, with no coins, in `nvram-defaults/<set>/` under the data directory. Each run
starts from a copy of it.

| Step | Command | |
|---|---|---|
| Discover | `discover.php` | Every set with coins, or `--sets a,b` / `--sets @file`. Resumable: interrupt and run again to continue |
| Retry | `discover.php --retry-errors` | Sets that ended in error, e.g. after adding ROMs or CHDs |
| Rerun | `discover.php --force --sets ...` | Sets that already have a result |
| Verify | `discover.php --verify` | A second run on fresh directories confirms each success at its location |
| Data file | `discover.php --dat` | Writes `credits.dat` from the verified successes |

Arguments after `--` are passed to MAME.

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
sets not listed use the defaults. A key may carry a MAME version constraint (`konami/ksys573.cpp@<0.270`):

| File | Purpose |
|---|---|
| `ignore.txt` | Sets not worth discovering (fruit machines, poker…), each with its cause. |
| `tuning.txt` | Run settings for sets needing other than the defaults (slow CD/HDD systems, boot behaviour, no DRC). |
| `overrides.txt` | Reviewed behaviour discovery cannot measure (e.g. coins buying health), applied over the result. |

## Output

| File | Content |
|---|---|
| `results/mame_<version>/results.tsv` | One line per set: status, reason and discovered data; `needs_setup` sets wait for a first-boot setup (calibration, settings) or do not work. |
| `results/mame_<version>/credits.dat` | Verified entries only, consumed by the MAME plugin. |
| `results/mame_<version>/logs/<set>.log` | MAME output of sets that ended in error. |
| `cache/mame_<version>/index.tsv` | Systems from `mame -listxml`, built once per version. |

## Plugin

[PLUGIN_NOTES.md](PLUGIN_NOTES.md) lists what the runtime MAME plugin must handle, from what discovery found.

## License

MIT, see [LICENSE](../LICENSE).

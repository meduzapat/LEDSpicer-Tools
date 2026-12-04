# mame-credits guide

Setup, runs and investigation steps; see [README.md](README.md) for what the tool does.

## Setup

One MAME build per version, side by side, each with its own run directory:

| Path | Content |
|---|---|
| `~/DeleteMe/mame0264/`, `~/DeleteMe/mame0289/` | MAME clones, one tag each |
| `~/bin/mame0264`, `~/bin/mame0289` | Links to the binaries; `~/bin/mame` links the default one |
| `~/DeleteMe/run-<version>/bin/mame` | Link to that version's binary |
| `~/DeleteMe/run-<version>/mame.ini` | Only `rompath ...`: that version's roms, bios and CHDs |
| `~/DeleteMe/mame-credits-run/` | Shared data directory: `results/` and `cache/` of every version |

A new version, from an existing clone:

```bash
git clone ~/DeleteMe/mame0264 ~/DeleteMe/mame0289
cd ~/DeleteMe/mame0289 && git remote set-url origin https://github.com/mamedev/mame.git && git fetch --tags origin && git checkout mame0289
make -j$(nproc) TOOLS=0 REGENIE=1 PRECOMPILE=0 USE_WAYLAND=1 USE_QTDEBUG=0 NOWERROR=1
ln -sfn ~/DeleteMe/mame0289/mame ~/bin/mame0289
mkdir -p ~/DeleteMe/run-0289/bin && ln -sfn ~/bin/mame0289 ~/DeleteMe/run-0289/bin/mame
echo 'rompath <roms>;<bios>;<CHDs>' > ~/DeleteMe/run-0289/mame.ini
```

Shell function picking the version (`~/.bashrc`):

```bash
mcrun() { local v=$1; shift; (cd ~/DeleteMe/run-$v && PATH=$PWD/bin:$PATH /home/meduza/workspaces/PHP/LEDSpicer-Tools/mame-credits/discover.php --data ~/DeleteMe/mame-credits-run "$@"); }
```

Check: `mcrun 0289 --data /tmp/smoke --sets phoenix` ends in `success` (then `rm -rf /tmp/smoke`).

## Runs

| Step | Command | Notes |
|---|---|---|
| Discover | `mcrun 0264` | Resumable: interrupt with Ctrl+C, run again to continue |
| Retry failures | `mcrun 0264 --retry-errors` | After fixes or added ROMs/CHDs |
| Rerun some sets | `mcrun 0264 --force --sets a,b` or `--sets @list.txt` | |
| Verify | `mcrun 0264 --verify` | Fresh run per success at its own location; overnight |
| Write credits.dat | `mcrun 0264 --dat` | Verified successes only |

Versions: results, logs and the index are per version (`results/mame_0289/`). A run uses the other
versions' verified rows as hints, so verify one version before running the next. `@<version>` lines in
`config/` apply to that version only. Run one version at a time.

## Investigating a set

Ask for a sample ROM and reproduce before guessing; agree on a workaround before applying one.
Commands run in `~/DeleteMe/run-<version>` with `PATH=$PWD/bin:$PATH`.

| Question | How |
|---|---|
| What did MAME print? | `results/mame_<version>/logs/<set>.log` (errors only) |
| Does MAME alone run it? | `mame <set> -video none -sound none -nothrottle -str 60` |
| Where does it crash? | Same with the script, under gdb: `MAMECREDITS_OUT=/tmp/out SDL_VIDEODRIVER=dummy gdb -batch -ex run -ex bt --args mame <set> ... -autoboot_script <tool>/mame-credits/lua/discover.lua` |
| Which script action? | A copy of `discover.lua` with traces and switches, then cut actions until the crash goes (the ZR107 soft reset was found that way) |
| How does the game behave? | Play it: coins, credits, Start; report screenshots |

## Tests

From the repository root:

```bash
composer install
vendor/bin/phpunit
find tests -name '*Test.lua' -print0 | xargs -0 -n1 lua5.4
```

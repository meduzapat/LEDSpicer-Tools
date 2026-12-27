# ui

A local web interface for the tools, served by PHP's built-in server. It runs the tools' own command lines and
reads their output files; nothing the tools do needs it.

> Status: in development.

## Requirements

- Linux.
- PHP ≥ 8.1 CLI with the pcntl extension (the tools need XMLReader and DOM as well).

## Usage

Installation and first steps: see the [main README](../README.md#installation).

```bash
ui/serve.php --work ~/ledspicer-work
```

Times show in the system time zone (`TZ` if set, else `/etc/localtime`).

Then open http://127.0.0.1:16164/. The working directory (created when missing) holds everything the UI and the tools write:

| Path | Content |
|---|---|
| `settings.ini` | Listen address and port, runs kept, profiler jobs (empty = CPU count), the MAME directory, Home's results. Address and port apply on the next start. |
| `results/`, `cache/`, `seeds/` | The profiler's `--data` directory, shared by every MAME version. |
| `runs/current/` | The run in progress: `run.sh`, `pid`, `log`, `exit` once it ended, `stopped` after Stop, `steps.txt` with the steps of Home it goes through. |
| `runs/<start>/` | Ended runs, the newest kept (settings: runs kept). A run's Pack button downloads it as .tar.xz with its results and logs. |
| `lists/<name>.txt` | Set lists, one set per line, shared by every version; usable as `discover.php --sets @file`. |
| `tests/` | Plugin tests: `session/` while one runs (MAME's output, the plugin's lines in `events`), `<version>.tsv` with each tested set's result, failed rows and issues. |
| `output/` | Default destination of gameData.xml and each version's published `credits-<version>.dat`. |

Home asks which results to make and shows the steps they need (`Steps`). A step's state comes from the files alone:
a result missing or older than its seed, a success not verified, a published file older than what it is made of.
Continue runs the steps that miss something, in order, so it also finishes a stopped run. "Profile everything again"
saves the moment in `settings.ini`; results older than it count as missing.

Runs are started detached, in their own session: closing the browser or stopping the server does not stop them.
Stop sends SIGTERM to the whole run; the profiler finishes the sets in flight and resumes on the next run.
Only one run at a time, as the profiler requires.

A plugin test runs MAME with `-plugin coinop` on a copy of the set's seed. `ui/tap.php` connects to the plugin's
port (its `plugin.cfg`, else 16163), says `hi` and writes every line with the time until MAME quits; it reconnects
after a reset and never closes first, since MAME dies writing to a closed connection. Stop MAME kills it (MAME can
ignore SIGTERM); nothing is lost, the NVRAM is a throwaway copy.

## MAME versions

A MAME version is one directory holding the `mame` binary and its `mame.ini`; the ini's ROM and CHD paths can be
absolute, relative ones are inside that directory. Adding one creates `mame.ini` with `mame -createconfig` when it is
missing and the missing ROM and plugin directories inside it. Tools run from that directory with it first on
`PATH`, so they find that `mame` and its `mame.ini`.

The MAME Coin-Op plugin reads `credits.dat` from its own folder, so each version needs its own `coinop` folder:
a real directory in that version's `plugins/`, with the plugin's files linked from its checkout and `credits.dat`
linked to the version's published dat. Linking the whole checkout instead makes every version share one dat.

```bash
mkdir ~/mame0289/plugins/coinop && cd ~/mame0289/plugins/coinop
ln -s ~/LEDSpicer-MAME-CoinOp/{init.lua,plugin.json,coinop} .
ln -s ~/ledspicer-work/output/credits-0289.dat credits.dat
```

The version page shows whether the plugin and its `credits.dat` are there; Publish writes the dat.

## Security

The UI starts processes on the machine it runs on and has no login. Keep the default listen address,
`127.0.0.1`, unless the network is trusted.

Other web pages open in the same browser are kept out by the router: a request must name this server by IP
address, `localhost` or the configured host (a DNS rebinding attack uses its own name), and a POST must come
with the browser's `Origin` of this server (a cross-site form carries its own). Both fail with 403. Reaching
the UI by another host name, such as a LAN name, is refused for the same reason; use its IP address.

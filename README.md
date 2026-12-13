# LEDSpicer-Tools

Standalone tools for the [LEDSpicer](https://github.com/meduzapat/LEDSpicer) project.
Each tool lives in its own directory and is independent of LEDSpicer's code; classes the tools share
(the MAME binary, per-set config rules, TSV files) live in `common/` (namespace `LEDSpicerTools\Common`).

| Tool | Description |
|---|---|
| [gamedata](gamedata/) | Generates LEDSpicer's gameData v2 file (players, coins, controls) from MAME's -listxml. |
| [mame-credits](mame-credits/) | Discovers per-game credit counters, start inputs and free play by running MAME headless. |
| [ui](ui/) | Local web interface: MAME versions, profiler runs and their results. |

## Installation

The tools need Linux, Git and PHP 8.1 or newer, nothing else: no Composer, no web server.
On Ubuntu or Debian:

```bash
sudo apt install git php-cli php-xml
git clone https://github.com/meduzapat/LEDSpicer-Tools.git ~/LEDSpicer-Tools
```

Update later with `git -C ~/LEDSpicer-Tools pull`.

## Running

Start the web interface, giving it a working directory for everything the tools write (created when missing):

```bash
php ~/LEDSpicer-Tools/ui/serve.php --work ~/ledspicer-work
```

Open http://127.0.0.1:16164/ in a browser on the same computer. The interface runs until Ctrl+C in that terminal;
runs it started keep going without it.

1. **MAME versions**: add your MAME directory, the one holding the `mame` binary. Keep the ROMs (or links to
   them) in the directories its `mame.ini` names; a missing `mame.ini` is created for you.
2. **Profiler**: pick the versions and sets, then Start. Follow the run on its page; you can close the browser.
3. **Results**: what the profiler found per version and set.

Every tool also runs from the command line; see each tool's README.

## Branches

| Branch | Purpose |
|---|---|
| `main` | Releases (tagged through GitHub Releases). |
| `development` | Trunk. Work branches off here and is squashed back into it. |

## Tests

Development only: Composer installs PHPUnit, the tools themselves need no packages.

```bash
composer install
vendor/bin/phpunit
find tests -name '*Test.lua' -print0 | xargs -0 -n1 lua5.4
```

Tests mirror the tool directories under `tests/`; reusable mocks are in `tests/mocks/`, helpers in `tests/tools/`.

## License

MIT, see [LICENSE](LICENSE). Generated data files are MIT as well.

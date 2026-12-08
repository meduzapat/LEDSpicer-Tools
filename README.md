# LEDSpicer-Tools

Standalone tools for the [LEDSpicer](https://github.com/meduzapat/LEDSpicer) project.
Each tool lives in its own directory and is independent of LEDSpicer's code; classes the tools share
(the MAME binary, per-set config rules, TSV files) live in `common/` (namespace `LEDSpicerTools\Common`).

| Tool | Description |
|---|---|
| [gamedata](gamedata/) | Generates LEDSpicer's gameData v2 file (players, coins, controls) from MAME's -listxml. |
| [mame-credits](mame-credits/) | Discovers per-game credit counters, start inputs and free play by running MAME headless. |

## Branches

| Branch | Purpose |
|---|---|
| `main` | Releases (tagged through GitHub Releases). |
| `development` | Trunk. Work branches off here and is squashed back into it. |

## Tests

```bash
composer install
vendor/bin/phpunit
find tests -name '*Test.lua' -print0 | xargs -0 -n1 lua5.4
```

Tests mirror the tool directories under `tests/`; reusable mocks are in `tests/mocks/`, helpers in `tests/tools/`.

## License

MIT, see [LICENSE](LICENSE). Generated data files are MIT as well.

# Notes for the LEDSpicer MAME plugin

What discovery found that the runtime plugin (reading `credits.dat`) must handle.

## Protocol

What the plugin reports to LEDSpicer is defined in the plugin repository (LEDSpicer-MAME-CoinOp,
`PROTOCOL.md`). `profile` in `credits.dat` names the game's behaviour; its rule for `started` is in the
dat header. Detection writes `press` (a start press dropped the counter) or `press_timer` (it also dropped on its
own); `coin`, `extend` and `pool` come from overrides after testing:

- `coin`: the coin starts the game at the price (Gun Fight, Super Monaco GP); a start input is a continue.
- `extend`: coins add health or time (Gauntlet, PlayChoice-10). No credit is spent at start: the join input is
  the start, and the entry has no credits line (coins are consumed; Gauntlet's only moving byte is a COIN1 tally).
- `pool`: coins wait per player until a start turns them into lives (4 player TMNT, The Simpsons); in play a
  coin converts at once, so the counter drops with no press. TMNT takes the coins ~12 s after the press, when the
  game begins; The Simpsons' join timer converts them by itself.

Some games start a player on more than one input (TMNT: button 1 or 2; The Simpsons: start, button 1 or 2):
`startN=P1_BUTTON1/P1_BUTTON2,1`, any of them starts.

## Findings

- **Read the credits at launch, never assume 0.** Many games keep credits in NVRAM (EEPROM, CMOS,
  battery RAM) across sessions (Shadow Dancer, Neo Geo). Report the current count in the launch message.
- **`started <player>` comes from the credit counter going down**, not from an input: games also start
  by themselves when a countdown runs out (`profile=press_timer`, e.g. Psychic 5, PGM), and a start press
  without credits starts nothing.
- **One `credits.dat` per MAME version** (`results/mame_<version>/`): locations move between versions, so the
  plugin loads the file of the running version. `family=<name>` means the credits line of the `@<name>:` entry
  (a BIOS family whose parents agree, e.g. Neo Geo).
- **Locations:** `space=share` means `cpu` is a memory share tag and `address` an offset in it
  (`manager.machine.memory.shares[tag]:read_u8(offset)`); a memory mapper moves those at runtime.
  `space=ram` means `cpu` is a RAM device tag (main RAM a CPU installs at startup, PlayStation based
  boards) and `address` an offset: `emu.item(manager.machine.devices[tag].items["0/m_pointer"]):read(offset)`.
  `space=item:<name>` means `cpu` is a device tag and `address` a byte offset in its save state item `<name>`
  (chip RAM no CPU maps as RAM: rackemup's K007342; RAM a device installs at runtime: Eagle's `m_simm[0]`).
  With `item = emu.item(manager.machine.devices[tag].items[name])`, the byte is
  `(item:read(address // item.size) >> (8 * (address % item.size))) & 0xff` (words in host order, little endian).
  A word addressed space (`space.shift == -1`, Cinematronics) reports byte addresses, low byte first:
  `read_u16(address >> 1)`, low byte when `address` is even, high byte when odd.
- **Encodings:** `bin`, `bcd`, `any` (never seen above 9: read as binary), `digits` / `digits_le`
  (one decimal digit per byte, size 2), `bin/N` (binary in N parts per credit: credits = value // N, thndrx2 `bin/12`).
- **Per player:** `credits1=`/`credits2=` when each player has a counter (TMNT); coinage can differ per
  slot (`coinage=1/1|1/2`, Neo Geo MVS).
- **Start inputs** are the start input, a player button or the pedal (roadblst), as MAME input tokens.
- **Not in `credits.dat`:** sets that never succeeded, or are ignored (see the profiler README, known issues).
  The plugin reports them as unknown; users can profile them by hand.
- **Launch message DIPs:** read the switches in `dips=` live and report their setting names (free play,
  coinage, cabinet, coin slots, players). Settings kept in EEPROM/NVRAM menus are not readable that way.

# Converting MAME listxml to gameData v2

A step-by-step mapping from MAME `-listxml` to the gameData v2 file that the LEDSpicer emitter reads (LEDSpicer development 95b5658). It covers only how to convert a set that the filters keep. Which sets to keep (catver, config files) is in README.md. The full format rules are in gamedata-v2-spec.md.

## 1. What to read from listxml

Per `<machine>`, read only these:

| listxml | Used for |
| --- | --- |
| `machine@name` | `n` |
| `machine@cloneof` | M or K placement |
| `input@players` | `ps` |
| `input@coins` | `cs` (omit when absent or 0) |
| `control@type` | `C@t` (joysticks converted, see 2) |
| `control@player` | which player the control belongs to (absent = player 1) |
| `control@buttons` | `b` |
| `control@ways`, `ways2`, `ways3` | `C@w` of each joystick |

Ignore everything else, including `minimum`, `maximum`, `sensitivity`, `keydelta`, `reverse`, `service` and `tilt`.

## 2. Build each player's control list

Group the `<control>` elements by player (`player` attribute, default 1), keeping listxml order inside each player.

For each control, write `C` elements:

| listxml `type` | Written |
| --- | --- |
| `joy` | `<C t="joy" w="ways"/>` |
| `doublejoy`, `triplejoy` | 2 or 3 `joy`, with `ways`, `ways2`, `ways3` as their `w` |
| `stick` | `<C t="joy" w="analog"/>` |
| `dial`, `paddle`, `pedal`, `trackball`, `lightgun`, `mouse`, `positional`, `only_buttons` | `<C t="type"/>` |
| anything else | `joy`, as the emitter would read it, listed in the review report |

`w` is the listxml value unchanged, written only when present. Nothing else goes on a `C` (no `b`, no `p`).

Then sort the player's list so controls with `w` come first, keeping their relative order. The emitter gives ways values to controllers by position, so a dial listed before a joystick would get the joystick's ways.

The player's layout is the resulting list of `C` elements.

## 3. Deduplicate layouts into L lines

Two players with identical `C` lists share one `L`. Give the most used layout the lowest id (id order doesn't matter to the emitter, it only keeps the file stable).

```xml
<L id="1"><C t="joy" w="8"/></L>
```

## 4. Write the M line

- `n` = machine name (first attribute).
- `ps` = `input@players`.
- `cs` = `input@coins`. Omit it when absent or 0; the emitter treats a missing `cs` as 0.
- `c` = the `L` id per player, for players 1 to the highest player that has controls, comma separated. Players in between with no controls get an empty slot (`c="2,,2"`); the generator excludes such sets from -listxml as `control_gap` (a broken driver), so a slot is empty only through an override. Never list more slots than `ps`.
- `b` = buttons per player, from that player's `control@buttons`. If all players with a slot have the same value, write it once (`b="2"`). Otherwise write a list with one entry per `c` slot, using `0` for empty slots (`b="6,0,2"`). Omit `b` when no player has buttons. If one player's controls report different button counts, use the highest and list the set in the review report.
- `cab` is not written yet.

## 5. Clones become K lines

Write each parent `M` in alphabetical order, followed by its clones in alphabetical order. A clone is a `K` that writes only `n` plus the attributes whose value differs from the parent's (`ps`, `cs`, `c`, `b`); a value the parent has and the clone doesn't is written as `0`. An identical clone is just `<K n="…"/>`. A clone whose parent was filtered out is written as its own `M`.

## 6. File order

1. `<GD v="2" mame="0.264"/>`
2. All `L` lines.
3. The `M` / `K` lines.

Write one element per line, with no indentation and LF line endings.

## Worked examples

The listxml inputs below are abridged to the attributes that matter.

### Simple 2-player joystick, parent and clones

```xml
<machine name="puckman"><input players="2" coins="2">
  <control type="joy" player="1" ways="4"/><control type="joy" player="2" ways="4"/></input></machine>
<machine name="pacman" cloneof="puckman"><input players="2" coins="2">
  <control type="joy" player="1" ways="4"/><control type="joy" player="2" ways="4"/></input></machine>
<machine name="puckmanb" cloneof="puckman"><input players="2" coins="1">
  <control type="joy" player="1" ways="4"/><control type="joy" player="2" ways="4"/></input></machine>
```
```xml
<L id="1"><C t="joy" w="4"/></L>
<M n="puckman" ps="2" cs="2" c="1,1"/>
<K n="pacman"/>
<K n="puckmanb" cs="1"/>
```
No `b`, because these sets have no buttons. The emitter outputs P1/P2_JOYSTICK1 with 4WAYS, plus PLAYER1, PLAYER2, 2_COINS and 2_PLAYERS.

### Buttons only (no controller)

```xml
<machine name="pacland"><input players="2" coins="2">
  <control type="only_buttons" player="1" buttons="3"/><control type="only_buttons" player="2" buttons="3"/></input></machine>
```
```xml
<L id="4"><C t="only_buttons"/></L>
<M n="pacland" ps="2" cs="2" c="4,4" b="3"/>
```
Keep this set. The emitter outputs P1/P2_BUTTON1..3 and the groups, with no controller element.

### Twin stick

```xml
<machine name="robotron"><input players="2" coins="3">
  <control type="doublejoy" player="1" ways="8" ways2="8"/><control type="doublejoy" player="2" ways="8" ways2="8"/></input></machine>
```
```xml
<L id="7"><C t="joy" w="8"/><C t="joy" w="8"/></L>
<M n="robotron" ps="2" cs="3" c="7,7"/>
```
The emitter outputs Px_JOYSTICK1 and Px_JOYSTICK2, each with 8WAYS.

### Different buttons per player, and a player without controls

```xml
<machine name="sfx"><input players="3" coins="1">
  <control type="joy" player="1" buttons="6" ways="8"/><control type="dial" player="3" buttons="2"/></input></machine>
```
```xml
<L id="2"><C t="joy" w="8"/></L>
<L id="3"><C t="dial"/></L>
<M n="sfx" ps="3" cs="1" c="2,,3" b="6,0,2"/>
```
Player 2 has an empty slot. PLAYER1..3 are still emitted, because they come from `ps`. The format allows this, but from -listxml the generator excludes such a set as `control_gap`.

### Mixed controls for one player (sort ways first)

```xml
<machine name="mixed"><input players="1" coins="1">
  <control type="dial" player="1" buttons="2"/><control type="joy" player="1" buttons="2" ways="8"/></input></machine>
```
```xml
<L id="9"><C t="joy" w="8"/><C t="dial"/></L>
<M n="mixed" ps="1" cs="1" c="9" b="2"/>
```
The joystick is moved before the dial. Kept in listxml order, the emitter would emit P1_DIAL1_8WAYS.

### No controls at all

```xml
<machine name="nocontrol"><input players="2" coins="1"/></machine>
```
```xml
<M n="nocontrol" ps="2" cs="1"/>
```
This is valid for the emitter, which outputs only the groups. Whether to keep such sets is a filter decision, not an emitter rule.

## Self-check before writing the file

- Every name appears once.
- Every `K` follows an `M`.
- Every `c` id exists as an `L`.
- `c` has no more slots than `ps`.
- `b` is absent, a single value, or the same length as `c`.
- No `C` without `w` comes before a `C` with `w` in the same `L`.
- `C` has only `t` and `w`, `t` is `joy` or a non-joystick type, and `w` appears only on `joy`.
- The checks on `ps`, `c` and `b` run on each `K` merged over its `M`.

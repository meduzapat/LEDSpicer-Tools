-- Discovery for one set, run by MAME through -autoboot_script.
-- Writes key=value lines to $MAMECREDITS_OUT and exits MAME.

-- MAME runs the autoboot script again on every machine reset; the first run owns the search.
if MAMECREDITS_STARTED then
	return
end
MAMECREDITS_STARTED = true

local here     = debug.getinfo(1, "S").source:match("^@(.-)[^/]*$")
local Search   = dofile(here .. "search.lua")
local patterns = dofile(here .. "patterns.lua")
local Regions  = dofile(here .. "regions.lua")
local settings = dofile(here .. "settings.lua")

local regions, location, where, snapshot, isItem = Regions.list, Regions.location, Regions.where, Regions.snapshot, Regions.isItem

-- Per-set settings from config/tuning.txt, "name=value,...".
local tuning = {}
for name, value in (os.getenv("MAMECREDITS_TUNING") or ""):gmatch("([%w_]+)=([^,]+)") do
	tuning[name] = tonumber(value) or value
end

-- Emulated seconds.
local IDLE         = 1.0  -- quiet window that exposes self changing bytes
local HOLD         = 0.1  -- coin switch closed
local SETTLE       = 1.0  -- after the coin, before reading the result
local COIN_LATE    = 3.0  -- more for a coin that credited nothing yet
local START_HOLD   = 0.5  -- start button pressed; shorter presses are missed (tmnt)
local START_SETTLE = 3.0  -- after the start button, before reading the result
local BOOT_MAX     = tuning.boot or 90 -- coins inserted until a counter is confirmed, also after a reset
local RESET        = tuning.reset or SETTLE -- after a soft reset: a game loading after it takes coins, not starts (fax)
-- Boot without coins on a power cycled run, or on every run when tuned: games counting coins during boot
-- may sit at their credit limit when it ends and take no more, even after a soft reset (altbeast).
local QUIET_BOOT = tuning.quiet_boot or 30
-- Longer than the time Search's MAX_SPACING coins take: slow timers that look like
-- "+1 every few coins" change in it.
local LONG_IDLE = 10

local CONFIRM_CHANGES = 3  -- credit steps a candidate needs to count as found
local ENCODE_CREDITS  = 10 -- credit count that separates BCD (0x10) from binary (0x0a)
local TEXT_STEP       = 16 -- farthest a text label's next cell is, in either direction
local MAX_BUTTONS     = 8  -- player buttons tried as start when there is no start input
local START_CREDITS   = 4  -- credits needed before another player's start
-- Rounds through the start inputs: a press may only leave an info screen (toki) or land where the
-- game ignores it (psychic5).
local START_ROUNDS = 3
local START_PAUSE  = 5 -- emulated seconds between rounds

local machine = manager.machine
local ioport  = machine.ioport

-- Frame subscription (MAME 0.254+); report() referencing it keeps it from being collected, which unsubscribes.
local subscription

-- Writes the result file, keys sorted; a run the time cap ends keeps the last one saved.
local function save(values)
	local file  = assert(io.open(os.getenv("MAMECREDITS_OUT"), "w"))
	local names = {}
	for name in pairs(values) do
		names[#names + 1] = name
	end
	table.sort(names)
	for _, name in ipairs(names) do
		file:write(name, "=", tostring(values[name]), "\n")
	end
	file:close()
end

local function report(values)
	save(values)
	if subscription then
		subscription:unsubscribe()
	end
	machine:exit()
end

-- Token with the player: without it every player's button 1 is "P1_BUTTON1".
local function token(input)
	return ioport:input_type_to_token(input.type, input.player)
end

-- An input: every field with the token, nil when none. Boards with modes declare a field per mode and read
-- only the selected mode's (gmgalax: COIN1 of Galaxian and of Ghost Muncher), so all of them are pressed.
local function field(name)
	local fields = {}
	for _, port in pairs(ioport.ports) do
		for _, candidate in pairs(port.fields) do
			if token(candidate) == name then
				fields[#fields + 1] = candidate
			end
		end
	end
	return fields[1] and fields
end

local function matches(text, list)
	text = text:lower()
	for _, pattern in ipairs(list) do
		if text:find(pattern) then
			return true
		end
	end
	return false
end

local function isFreePlay(text)
	return matches(text, patterns.freeplay.include) and not matches(text, patterns.freeplay.exclude)
end

-- Whether every setting of a switch names a number: a players switch says how many ("Play Mode" is "2 Players /
-- 3 Players" on kod, "Chase / Tag" elsewhere).
local function numbered(switch)
	for _, setting in pairs(switch.settings) do
		if not setting:find("%d") then
			return false
		end
	end
	return true
end

-- Free play DIP switches: a dedicated switch ("dip") or a coinage setting ("dip_coinage").
-- Each entry carries the setting that turns free play off.
local function freePlaySwitches()
	local switches = {}
	for _, port in pairs(ioport.ports) do
		for name, switch in pairs(port.fields) do
			if switch.type_class == "dipswitch" then
				local off, free
				for value, setting in pairs(switch.settings) do
					if matches(setting, patterns.off) then
						off = off or value
					end
					if isFreePlay(setting) then
						free = value
					end
				end
				if isFreePlay(name) and off then
					switches[#switches + 1] = {kind = "dip", switch = switch, off = off, on = switch.defvalue ~= off}
				elseif free then
					local paid
					for value, setting in pairs(switch.settings) do
						if matches(setting, patterns.coin1) or (not paid and not isFreePlay(setting)) then
							paid = value
						end
					end
					switches[#switches + 1] = {kind = "dip_coinage", switch = switch, off = paid, on = switch.defvalue == free}
				end
			end
		end
	end
	return switches
end

-- DIP switches LEDSpicer reports at launch, as sorted "kind=port/mask" references; the plugin reads
-- their live settings by name. A dedicated free play switch is one of them.
local function dipReferences(freePlay)
	local function reference(kind, switch)
		return string.format("%s=%s/%x", kind, switch.port.tag, switch.mask)
	end
	local list = {}
	for _, entry in ipairs(freePlay) do
		if entry.kind == "dip" then
			list[#list + 1] = reference("freeplay", entry.switch)
		end
	end
	for _, port in pairs(ioport.ports) do
		for name, switch in pairs(port.fields) do
			if switch.type_class == "dipswitch" then
				for _, group in ipairs(patterns.dips) do
					for _, pattern in ipairs(group) do
						local slot = name:lower():match(pattern)
						if slot and (group.kind ~= "players" or numbered(switch)) then
							list[#list + 1] = reference((group.kind:gsub("%%1", slot)), switch)
						end
					end
				end
			end
		end
	end
	table.sort(list)
	return table.concat(list, ",")
end

-- Inputs that may start a game for a player: its start input, its buttons in order, then its pedal
-- (roadblst: "press pedal to start").
local function startInputs(player)
	local inputs = {field("START" .. player)}
	for number = 1, MAX_BUTTONS do
		inputs[#inputs + 1] = field("P" .. player .. "_BUTTON" .. number)
	end
	inputs[#inputs + 1] = field("P" .. player .. "_PEDAL")
	return inputs
end

local function wait(seconds)
	local target = emu.time() + seconds
	while emu.time() < target do
		coroutine.yield()
	end
end

-- An analog input (pedal) is pressed fully: 1 barely moves it.
local function press(input, seconds)
	for _, switch in ipairs(input) do
		switch:set_value(switch.is_analog and switch.mask or 1)
	end
	wait(seconds)
	for _, switch in ipairs(input) do
		switch:set_value(0)
	end
end

local function softReset()
	machine:soft_reset()
	wait(RESET)
end

local function isDigit(byte)
	return byte >= 1 and byte <= 9
end

-- An ASCII digit: on-screen credit text ("CREDITS: 1", mk). A counter read after a few coins holds a few credits,
-- never 0x30 or more.
local function isText(byte)
	return byte >= 0x30 and byte <= 0x39
end

-- Credits on a text label, as the plugin reads them: the digits of its cells, `step` bytes apart (negative: right to
-- left), other characters blank; a hidden label (no digits) holds none.
local function label(found)
	local digits = ""
	for cell = 0, found.size - 1 do
		local byte = found.region.peek(found.offset + cell * found.step)
		if isText(byte) then
			digits = digits .. byte - 0x30
		end
	end
	return tonumber(digits) or 0
end

-- A found counter: where it is and how it counts, nil for a digit without tens (a display digit
-- cycling 0-9) or a scaled counter off the main CPU (sound CPUs count coin sounds in parts: ninjakd2a).
-- A "digits" counter has wrapped past 9, so its tens digit is the neighbour holding 1-9:
-- before it (address = tens, "digits") or after it ("digits_le").
-- Text is the ones cell of a label ("text", its `step` to the next cell unknown until widen()), nil unless `text`
-- is searched; it has no credit limit: past 9 its digit moves or wraps.
local function newCounter(list, candidate, state, text)
	local index, offset = Search.split(candidate)
	local region        = list[index]
	if state.unit and region.rank > 1 then
		return nil
	end
	local found = {
		candidate = candidate, state = state, region = region, offset = offset, address = region.first + offset - 1, size = 1,
		encoding = state.unit and "bin/" .. state.unit or Search.encodingName(state.encoding), unit = state.unit,
		credits = state.credits, spacing = state.spacing,
		autoStart = state.autoStart, limit = state.limit,
	}
	if isText(region.peek(offset)) then
		if state.unit or not text then
			return nil
		end
		found.encoding, found.step, found.limit = "text", 1, nil
	elseif found.encoding == "digits" then
		local size = region.last - region.first + 1
		found.tens = offset > 1 and isDigit(region.peek(offset - 1)) and offset - 1
			or offset < size and isDigit(region.peek(offset + 1)) and offset + 1
		if not found.tens then
			return nil
		end
		found.size = 2
		if found.tens < offset then
			found.address = found.address - 1
		else
			found.encoding = "digits_le"
		end
	end
	return found
end

local function value(found)
	if found.step then
		return label(found)
	end
	local ones = Search.decode(found.region.peek(found.offset), found.encoding)
	return found.tens and found.region.peek(found.tens) * 10 + ones or ones
end

-- Most plausible first: counters before text (a last resort: a label shows the credits only while on screen),
-- plain before scaled, fewest credits per coin pattern (coinage defaults to 1 coin, 1 credit), then the region rank,
-- then the lowest address.
local function sort(counters)
	table.sort(counters, function(a, b)
		if (a.step == nil) ~= (b.step == nil) then
			return a.step == nil
		end
		if (a.unit == nil) ~= (b.unit == nil) then
			return a.unit == nil
		end
		if a.credits ~= b.credits then
			return a.credits < b.credits
		end
		if a.region.rank ~= b.region.rank then
			return a.region.rank < b.region.rank
		end
		return a.address < b.address
	end)
	return counters
end

-- The counters not `excluded`, in order.
local function kept(counters, excluded)
	local list = {}
	for _, found in ipairs(counters) do
		if not excluded[where(found)] then
			list[#list + 1] = found
		end
	end
	return list
end

-- Coins until bytes step like a credit counter, leaving out the `excluded` locations, text too with `text`; returns
-- them sorted and the seconds the game took to count credits (its boot time, at most).
local function findCounters(list, coin, excluded, text)
	local search   = Search.new()
	local before   = snapshot(list)
	local began    = emu.time()
	local deadline = began + BOOT_MAX

	-- Read every IDLE seconds: a byte that rises and falls back within a long window (term2's attract screen step,
	-- which a coin jumps forward) is no counter. The end time stays the same, so the coins keep their timing.
	local function idle(seconds)
		local target = emu.time() + seconds
		repeat
			wait(math.min(IDLE, target - emu.time()))
			local quiet = snapshot(list)
			search:idle(before, quiet, CONFIRM_CHANGES)
			before = quiet
		until emu.time() >= target
	end

	-- One cycle: idle window, then a coin.
	local function cycle()
		idle(IDLE)
		press(coin, HOLD)
		wait(SETTLE)
		local after = snapshot(list)
		search:coin(before, after)
		before = after
	end

	local function found()
		local counters, main = {}, false
		for _, entry in ipairs(search:confirmed(CONFIRM_CHANGES)) do
			counters[#counters + 1] = newCounter(list, entry.candidate, entry.state, text)
		end
		counters = kept(counters, excluded)
		for _, counter in ipairs(counters) do
			main = main or counter.region.rank <= 1
		end
		local plausible = {}
		for _, counter in ipairs(counters) do
			if not (main and Regions.isSoundCpu(counter.region.cpu)) then
				plausible[#plausible + 1] = counter
			end
		end
		return sort(plausible)
	end

	-- The long idle may still drop what a coin confirmed: a slow timer.
	local counters
	repeat
		cycle()
		counters = found()
		if #counters > 0 then
			idle(LONG_IDLE)
			counters = found()
		end
	until #counters > 0 or emu.time() > deadline
	if #counters == 0 then
		return {}
	end
	local boot = emu.time() - began

	-- More credits until BCD and binary differ, or the game stops accepting them.
	local saturated, limit = false, emu.time() + BOOT_MAX
	while not saturated do
		local leader = found()[1]
		if not leader or leader.step or value(leader) >= ENCODE_CREDITS or emu.time() > limit then
			break
		end
		local saved = search:save()
		for _ = 1, leader.spacing do
			local previous = search:save()
			cycle()
			-- A confirmed candidate that stopped on this coin hit its credit limit (myhero stops at 9 while
			-- its coin total goes on): it stays, at its limit; one that changed any other way is gone.
			for candidate, state in pairs(previous.candidates) do
				local index, offset = Search.split(candidate)
				if state.changes >= CONFIRM_CHANGES and search.candidates[candidate] == nil
					and list[index].peek(offset) == state.value then
					state.limit, search.candidates[candidate] = state.value, state
				end
			end
		end
		-- The leader stopping is the credit limit for the whole search; stopped, it keeps what the round settled
		-- (ninjakd2 shows BCD in a round's last coins). A dropped leader may be seeded again by the same coin:
		-- compare the state, not the key.
		local stopped = search.candidates[leader.candidate]
		if stopped ~= leader.state then
			local settled = stopped and stopped.limit and stopped or saved.candidates[leader.candidate]
			settled.limit, saved.candidates[leader.candidate] = leader.state.value, settled
			search:restore(saved)
			saturated = true
		end
	end

	-- Candidates confirmed while counting up to ENCODE_CREDITS have not seen a long idle yet.
	idle(LONG_IDLE)
	return found(), boot
end

-- Known locations to verify before searching, best first: "method,cpu,space,address,encoding;...".
local function hints()
	local list = {}
	for entry in (os.getenv("MAMECREDITS_HINTS") or ""):gmatch("[^;]+") do
		local method, cpu, space, address, encoding = entry:match("^([^,]+),([^,]+),([^,]+),(%x+),([^,]+)$")
		list[#list + 1] = {method = method, cpu = cpu, space = space, address = tonumber(address, 16), encoding = encoding}
	end
	return list
end

-- The counter a hint describes, or nil when no scanned region holds its address.
local function located(list, hint)
	for _, region in ipairs(list) do
		-- A share location (space "share") names the share and an offset in it, see location().
		local base = hint.space == "share" and region.shareTag == hint.cpu and region.first
			or region.cpu == hint.cpu and region.space == hint.space and 0
		local address = base and base + hint.address
		if address and address >= region.first and address <= region.last then
			local offset = address - region.first + 1
			local found  = {
				region = region, offset = offset, address = address, size = 1, encoding = hint.encoding, unit = Search.unit(hint.encoding),
			}
			if hint.encoding == "digits" then
				found.tens, found.offset, found.size = offset, offset + 1, 2
			elseif hint.encoding == "digits_le" then
				found.tens, found.size = offset + 1, 2
			elseif hint.encoding:find("^text") then
				local step = hint.encoding:match("^text/(%-?%d+)$")
				found.step, found.size = step and tonumber(step) or 1, step and 2 or 1
			end
			return found
		end
	end
end

-- Coins until a hinted counter confirms the way the search confirms one, searching its byte alone (the ones
-- digit of a digits pair, a label's credits); sets its coinage. Losing credits in the long idle is a start timer
-- (auto start). Text confirms only as text.
local function confirms(found, coin)
	local search, deadline = Search.new(), emu.time() + BOOT_MAX
	local function byte()
		return {string.char(found.step and value(found) or found.region.peek(found.offset))}
	end
	local before, state = byte(), nil
	repeat
		wait(IDLE)
		local quiet = byte()
		search:idle(before, quiet, CONFIRM_CHANGES)
		press(coin, HOLD)
		wait(SETTLE)
		before = byte()
		search:coin(quiet, before)
		state = (search:confirmed(CONFIRM_CHANGES)[1] or {}).state
	until state or emu.time() > deadline
	if not state or not found.step and isText(found.region.peek(found.offset)) then
		return false
	end
	wait(LONG_IDLE)
	search:idle(before, byte(), CONFIRM_CHANGES)
	found.credits, found.spacing, found.autoStart = state.credits, state.spacing, state.autoStart
	return search:count() == 1
end

-- Credits a counter gained since `old` ({byte, credits}), negative for a loss; a counter still "any"
-- takes the encoding that explains the smaller change (0x10 -> 0x09 is -1 in BCD, -7 in binary).
local function change(found, old)
	if found.encoding ~= "any" then
		return value(found) - old.credits
	end
	local new = found.region.peek(found.offset)
	local bin = new - old.byte
	local bcd = Search.isBcd(old.byte) and Search.isBcd(new) and Search.bcdDecode(new) - Search.bcdDecode(old.byte)
	if bcd and bcd ~= 0 and math.abs(bcd) < math.abs(bin) then
		found.encoding = "bcd"
		return bcd
	end
	return bin
end

local function mark(found)
	return {byte = found.region.peek(found.offset), credits = value(found)}
end

-- Credits `coin` adds to a counter over the counter's coins per step; slots may differ (rodland).
local function adds(found, coin)
	local old = mark(found)
	for _ = 1, found.spacing do
		press(coin, HOLD)
		wait(SETTLE + IDLE)
	end
	if found.region.peek(found.offset) ~= old.byte then
		return change(found, old)
	end
	-- A slot may credit late in play (robby COIN2: 1.8 s); a late change that is no credit is not this coin's
	-- (gaunt2's tally jumps by 20).
	local deadline = emu.time() + COIN_LATE
	while found.region.peek(found.offset) == old.byte and emu.time() < deadline do
		coroutine.yield()
	end
	local late = change(found, old)
	return late > 0 and late <= Search.MAX_STEP and late or 0
end

-- Coins a hinted counter up to ENCODE_CREDITS like the search does: a coin that adds nothing is the credit
-- limit, and the credits seen settle an "any" encoding (a byte BCD cannot hold is binary). A loss is a start
-- (a timer running out, gunfight's coin), which ends it without a limit. A scaled counter has its encoding and
-- its digit wraps past 9 (berzerk's 8a5: the 10th coin leaves 0 and the game deaf to starts): not coined.
local function saturate(found, coin)
	local deadline = emu.time() + BOOT_MAX
	while not found.unit and value(found) < ENCODE_CREDITS and emu.time() < deadline do
		local added = adds(found, coin)
		if added == 0 and not found.step then
			found.limit = found.region.peek(found.offset)
		end
		if added <= 0 then
			break
		end
	end
	if found.encoding == "any" and not Search.isBcd(found.region.peek(found.offset)) then
		found.encoding = "bin"
	end
end

-- After a reset: waits the boot time, then coins until each counter the coins raise gained `wanted` credits, or its
-- limit, or reached them from below (term2 wraps past 4), or took none for two coins (avsp P2 holds 3); ready at once
-- when all hold them (kept through the reset). A counter the coins leave alone is no counter of this coin (alien3u:
-- noise at 0, ssriders P3: at 236), nor one that falls more than a credit step (gtclassc: 0 to 253 and back) or
-- before it rose (shadfrceu P2: random bytes). One that falls after rising stops holding it up (doa P2: sound bytes),
-- a jump past a credit step is no credit unless a start proved the counter (shadfrceu: 3 to 25; ringrageu's
-- proven counter jumps 3 to 49), and nothing left to coin is not ready.
-- When nothing rose in half the boot time, the reset left the game deaf to coins (ddribble, now and then) and
-- another one wakes it; yukon takes coins 38 s after its boot time.
local function ready(counters, coin, wanted, boot, excluded)
	wait(boot)
	local deadline, deaf, woken   = emu.time() + BOOT_MAX, emu.time() + BOOT_MAX / 2, false
	local first, last, idle, fell = {}, {}, {}, {}
	local function baseline()
		local held = true
		for index, counter in ipairs(counters) do
			first[index], last[index], idle[index], fell[index] = value(counter), value(counter), 0, false
			held = held and first[index] >= wanted
		end
		return held
	end
	if baseline() then
		return true
	end
	while emu.time() < deadline do
		local risen, full, left = false, true, false
		for index, counter in ipairs(counters) do
			local key, now = where(counter), value(counter)
			excluded[key] = excluded[key] or last[index] - now > Search.MAX_STEP or now < last[index] and last[index] <= first[index]
				or nil
			if not excluded[key] then
				local need  = counter.limit and math.min(wanted, Search.decode(counter.limit, counter.encoding)) or wanted
				local jump  = not counter.proven and now - last[index] > Search.MAX_STEP
				fell[index] = fell[index] or now < last[index]
				idle[index], last[index] = now > last[index] and 0 or idle[index] + 1, now
				risen = risen or now > first[index]
				full  = full and (fell[index] or not jump and (now <= first[index] or now - first[index] >= need
					or first[index] < need and now >= need or idle[index] >= 2))
				left  = true
			end
		end
		if not left then
			return false
		end
		if risen and full then
			return true
		end
		if not risen and not woken and emu.time() >= deaf then
			softReset()
			wait(boot)
			baseline()
			woken = true
		end
		press(coin, HOLD)
		wait(SETTLE + IDLE)
	end
	return false
end

-- Whether `inputs`, pressed in order, take credits from any of `paid`.
local function spends(paid, inputs)
	local before = {}
	for index, found in ipairs(paid) do
		before[index] = mark(found)
	end
	for _, input in ipairs(inputs) do
		press(input, START_HOLD)
		wait(START_SETTLE)
	end
	for index, found in ipairs(paid) do
		if change(found, before[index]) < 0 then
			return true
		end
	end
	return false
end

-- Presses each of `player`'s start inputs, in up to START_ROUNDS rounds, until counters lose credits; returns
-- {token, cost, paid} (the input, the credits it took, the counters that paid) or nil, and whether any press
-- changed a counter. A press adds no credits: a counter that rises follows the inputs (sound, coin totals) and
-- is `excluded`. A button that pays after Start may answer the menu Start opened (pspikes: players, fax: category
-- then level): Start is the input when `menu` says so for the round's presses.
local function start(counters, player, excluded, menu)
	local inputs, changed = startInputs(player), false
	local starter         = field("START" .. player)
	for round = 1, START_ROUNDS do
		if round > 1 then
			wait(START_PAUSE)
		end
		for step, input in ipairs(inputs) do
			local before = {}
			for index, found in ipairs(counters) do
				before[index] = mark(found)
			end
			press(input, START_HOLD)
			wait(START_SETTLE)
			-- The smallest loss wins: display copies (ASCII digits, tiles) fall further when the text clears.
			local paid, cost = {}, nil
			for index, found in ipairs(counters) do
				changed = changed or value(found) ~= before[index].credits
				-- More than MAX_STEP credits gone, or more than it held, is no start, the byte is no credit counter
				-- (gijoe: COIN3's byte fell by 9 from 4); a scaled counter loses whole credits, one per player at most
				-- (thndrx2: 12; berzerk's START2: 2 of 16).
				local key  = where(found)
				local loss = -change(found, before[index])
				if loss < 0 then
					excluded[key] = true
				end
				local whole = not found.unit
					or loss <= player and before[index].byte - found.region.peek(found.offset) == loss * found.unit
				loss = loss <= Search.MAX_STEP and loss <= before[index].credits and whole and not excluded[key] and loss or 0
				if loss > 0 and (cost == nil or loss < cost) then
					cost, paid = loss, {}
				end
				if loss > 0 and loss == cost then
					paid[#paid + 1] = found
				end
			end
			if cost then
				for _, found in ipairs(paid) do
					found.proven = true
				end
				if starter and step > 1 and menu(paid, {table.unpack(inputs, 1, step)}) then
					input = starter
				end
				return {token = token(input[1]), cost = cost, paid = paid}, true
			end
		end
	end
	return nil, changed
end

-- A text label's second cell: every two-cell reading of the label, its next cell up to TEXT_STEP bytes either way
-- and the found cell its ones (it grows right: mk "9" to "10", the tens where the ones were) or its tens (it grows
-- left, the ones stay). From a reset, coins drop each reading that does not gain the credits they add; the nearest of
-- those left wins once it reads 10 or more. The credits a game keeps over resets may be past 9 already (mk's CMOS).
-- Stays one cell when the credits never pass 9 or no reading is left.
local function widen(found, coin, boot, excluded)
	softReset()
	if not ready({found}, coin, 1, boot, excluded) then
		return
	end
	local readings = {}
	for distance = 1, TEXT_STEP do
		for _, step in ipairs({distance, -distance}) do
			for _, offset in ipairs({found.offset, found.offset - step}) do
				local wide = {region = found.region, offset = offset, step = step, size = 2}
				wide.credits, readings[#readings + 1] = label(wide), wide
			end
		end
	end
	local deadline = emu.time() + BOOT_MAX
	while #readings > 0 and emu.time() < deadline do
		for _ = 1, found.spacing do
			press(coin, HOLD)
			wait(SETTLE + IDLE)
		end
		local kept = {}
		for _, wide in ipairs(readings) do
			local credits = label(wide)
			if credits == wide.credits + found.credits then
				if credits >= ENCODE_CREDITS then
					found.offset, found.address, found.step, found.size = wide.offset, found.region.first + wide.offset - 1, wide.step, 2
					found.encoding = "text/" .. wide.step
					return
				end
				wide.credits, kept[#kept + 1] = credits, wide
			end
		end
		readings = kept
	end
end

-- Reports the free play switches and turns free play off; false when the game has no paid setting.
local function disableFreePlay(result)
	local switches = freePlaySwitches()
	result.dips    = dipReferences(switches)
	local disabled = false
	for _, entry in ipairs(switches) do
		result.freeplay         = entry.kind
		result.freeplay_default = entry.on and "on" or "off"
		if entry.on then
			if not entry.off then
				return false
			end
			entry.switch.user_value, disabled = entry.off, true
		end
	end
	if disabled then
		softReset()
	end
	return true
end

-- Finds the credit counters into `run`: the regions, the counters sorted, the boot time and the method.
-- A confirmed hint replaces the search; verify mode only checks the hints and is false when none confirms, discovery
-- too when a hint coined the game.
local function locate(run, result)
	-- Device byte arrays are read from the start only when a hint points into one.
	local hinted, items = hints(), false
	for _, hint in ipairs(hinted) do
		items = items or isItem(hint.space)
	end
	run.list            = regions(items)
	local began, coined = emu.time(), false
	for _, hint in ipairs(hinted) do
		local found = located(run.list, hint)
		coined      = coined or found ~= nil
		if found and confirms(found, run.coin) then
			run.counters, run.boot, run.method = {found}, emu.time() - began, hint.method
			saturate(found, run.coin)
			return true
		end
	end
	if os.getenv("MAMECREDITS_MODE") == "verify" then
		return false
	end
	-- A failed hint's coins stay as credits and the search sees nothing rise (lastduel: 0.289's address on 0.264
	-- filled it to 9): the launcher boots the set again without hints.
	if coined then
		result.reason = "hint_failed"
		return false
	end
	run.counters, run.boot = findCounters(run.list, run.coin, run.excluded)
	-- Second search: coin lockout off, and device byte arrays too (rackemup's credits are in its K007342).
	-- Only then: their timers and sound registers step like credits and took over sets the address spaces
	-- solve (rimrockn, gt99).
	if #run.counters == 0 then
		machine.options.entries.coin_lockout:value(false)
		run.list               = regions(true)
		run.counters, run.boot = findCounters(run.list, run.coin, run.excluded)
		result.lockout_suspected = #run.counters > 0 and not isItem(run.counters[1].region.space) and "yes" or "no"
	end
	return true
end

-- A reset, then `coin` up to START_CREDITS.
local function recoin(run, coin, paid)
	softReset()
	return ready(paid, coin, START_CREDITS, run.boot, run.excluded)
end

-- Whether a coin joins its player (footchmp's 4 slots): from a reset, the first coin adds no credit, the next one
-- its credits (blasted's noise byte jumps 4).
local function joins(found, coin, boot)
	softReset()
	wait(boot)
	local credits = {value(found)}
	for _ = 1, 2 do
		press(coin, HOLD)
		wait(SETTLE + COIN_LATE)
		credits[#credits + 1] = value(found)
	end
	return credits[2] == credits[1] and credits[3] - credits[2] == found.credits
end

-- start()'s menu check, from two resets with `coin`: the presses spend only with Start. Once per run: the other players'
-- Start opens the same menu, and the resets cost the time cap (futari, espgal2).
local function menuCheck(run, coin)
	return function(paid, pressed)
		if run.menu == nil then
			run.menu = recoin(run, coin, paid) and not spends(paid, {table.unpack(pressed, 2)})
				and recoin(run, coin, paid) and spends(paid, pressed)
		end
		return run.menu
	end
end

-- Starts player 1, see start(): right after the coins, then from a reset when the leader starts by itself or
-- missed: a coin, then Start at once, before a start countdown runs out (PGM: 6 s). Counters that rose on a
-- press are gone, a new leader starts over; when none is left (hharry: coin totals confirm before the credits),
-- the search runs once more without them.
local function startFirst(run)
	local started, changed, again, reset = nil, false, true, false
	while #run.counters > 0 and not started do
		local leader = run.counters[1]
		if leader.autoStart or reset then
			softReset()
			ready({leader}, run.coin, 1, run.boot, run.excluded)
		end
		started, changed = start(run.counters, 1, run.excluded, menuCheck(run, run.coin))
		run.counters     = kept(run.counters, run.excluded)
		if #run.counters == 0 and again then
			softReset()
			run.counters, run.boot = findCounters(run.list, run.coin, run.excluded, run.text)
			again, reset           = false, false
		elseif run.counters[1] == leader and (reset or leader.autoStart) then
			break
		else
			reset = true
		end
	end
	return started, changed
end

-- The result columns of the players proven so far.
local function fillColumns(result, chosen, fields, costs, own, coinage, shared, separate)
	result.start_field, result.start_cost = table.concat(fields, "|"), table.concat(costs, "|")
	result.credit_scope                   = shared and "shared" or separate and "per_player" or ""
	if shared or separate then
		result.coins_per_credit = table.concat(coinage, "|")
	end
	if separate then
		-- An unproven encoding takes the one the other players' counters all proved (tmht P3 never passed 9).
		local proven = {}
		for _, counter in ipairs(own) do
			proven[counter.encoding] = counter.encoding ~= "any" or nil
		end
		local only = next(proven)
		if only and next(proven, only) == nil then
			for _, counter in ipairs(own) do
				counter.encoding = only
			end
		end
	end
	-- Every player's location when separate, else player 1's: an earlier save may hold more (harddunkj: P2 own, P3
	-- shared).
	local columns = {cpu = {}, space = {}, address = {}, size = {}, encoding = {}}
	for _, counter in ipairs(separate and own or {chosen}) do
		local cpu, space, address = location(counter)
		table.insert(columns.cpu, cpu)
		table.insert(columns.space, space)
		table.insert(columns.address, string.format("%x", address))
		table.insert(columns.size, counter.size)
		table.insert(columns.encoding, counter.encoding)
	end
	for name, values in pairs(columns) do
		result[name] = table.concat(values, "|")
	end
end

-- Every other player, then the coin mechs past them. A player's slot that adds to player 1's counter is shared
-- credits (rodland: 1 and 2 credits a coin); one that adds nothing may feed the player's own counter. Each player
-- starts from a reset with its own counter, else player 1's (shared, also players past the last slot: 2 slots for 4
-- players). An own counter counts only once its start spends from it: a byte that only steps with its slot may be a
-- coin tally. The players end at the first one without start inputs or whose start spends nothing (arabianm: COIN3
-- steps a byte START3 never spends); a slot past them is a coin mech, not a player (bagman: 2 players, 4 mechs), its
-- coinage taken when it adds to player 1's counter. Players mixing shared and own counters leave the entry player
-- 1's (scope unknown). Each counter keeps its own location (smashtv6: P1 on the sound CPU, P2 on the main CPU).
-- Last, so the encodings settled by every step are written.
-- False when a player's slot adds more than MAX_STEP credits: no credit counter does (mvsc2: a sound RAM byte took
-- +52); a mech may (bagman: 14), its coinage stays unknown.
local function startOthers(run, result, chosen, coins, first)
	local fields, costs, own = {first.token}, {first.cost}, {chosen}
	local coinage            = {chosen.spacing .. "/" .. chosen.credits}
	local shared, separate   = true, true
	local player             = 2
	while #startInputs(player) > 0 do
		fillColumns(result, chosen, fields, costs, own, coinage, shared, separate)
		save(result)
		local counters = {chosen}
		if coins[player] then
			local added = adds(chosen, coins[player])
			if added > Search.MAX_STEP then
				return false
			end
			coinage[player] = added > 0 and chosen.spacing .. "/" .. added or ""
			if added == 0 then
				-- Every counter the slot credits starts together, the one Start spends wins: the first may be a coin
				-- tally (kod P3). Player 1's counter again: the slot credits it too, slower than adds() waits (800fath).
				counters = {}
				for _, found in ipairs(findCounters(run.list, coins[player], run.excluded, run.text)) do
					if where(found) ~= where(chosen) then
						counters[#counters + 1] = found
					end
				end
				counters[1] = counters[1] or chosen
			end
		end
		softReset()
		local coin    = counters[1] == chosen and run.coin or coins[player]
		local started = ready(counters, coin, START_CREDITS, run.boot, run.excluded)
			and start(counters, player, run.excluded, menuCheck(run, coin))
		local counter = started and started.paid[1] or counters[1]
		-- A dead slot (avsp's default 2 players, 1 chute: COIN2 credits nothing): player 1's counter and coin.
		if not started and counter ~= chosen then
			softReset()
			started = ready({chosen}, run.coin, START_CREDITS, run.boot, run.excluded)
				and start({chosen}, player, run.excluded, menuCheck(run, run.coin))
			counter = started and chosen or counter
		end
		if not started then
			-- Player 2's own counter unproven: neither scope is.
			if player == 2 and counter ~= chosen then
				shared, separate = false, false
			end
			break
		end
		fields[player], costs[player] = started.token, started.cost
		shared   = shared and counter == chosen
		separate = separate and counter ~= chosen
		if separate then
			own[player], coinage[player] = counter, counter.spacing .. "/" .. counter.credits
		elseif not shared then
			-- The entry stays player 1's whatever the other players do: searching them only costs time (gaunt2).
			break
		end
		player = player + 1
	end
	for slot = #coinage + 1, #coins do
		local added   = adds(chosen, coins[slot])
		coinage[slot] = added > 0 and added <= Search.MAX_STEP and chosen.spacing .. "/" .. added or ""
	end
	fillColumns(result, chosen, fields, costs, own, coinage, shared, separate)
	return true
end

local function discover()
	local coins = {}
	while field("COIN" .. #coins + 1) do
		coins[#coins + 1] = field("COIN" .. #coins + 1)
	end
	if not coins[1] then
		return {status = "found", reason = "no_coin_field"}
	end
	local result   = {status = "found", freeplay = "none", lockout_suspected = "no"}
	local changed, priced
	result.requires, changed, priced = settings(tuning.dip, os.getenv("MAMECREDITS_SHAPE") or "", patterns.coin1[1])
	if changed then
		softReset()
	end
	if not disableFreePlay(result) then
		result.reason = "freeplay_only"
		return result
	end
	if os.getenv("MAMECREDITS_POWER_CYCLED") or tuning.quiet_boot then
		wait(QUIET_BOOT)
	end

	local run = {coin = coins[1], excluded = {}, method = "search"}
	-- Like a search without a counter, so the launcher power cycles it the same way.
	if not locate(run, result) then
		result.reason = result.reason or "no_reaction"
		return result
	end
	local started, changed = startFirst(run)
	-- Last resort when no counter took a start, on the power cycled run: on-screen credit text, from a reset, with the
	-- counters left. Not after a start that spent nothing: coins buying health or time spend no text either (gauntlet).
	-- Searched with the counters from the start, a label confirms in fewer coins than a counter needing several per
	-- credit and ends the search before it (trivialp: 3 coins a credit); on the first run it takes the time cap a set
	-- deaf until its power cycle needs (term2). Saved as it stands first: the time cap may end the run in it (galpanis).
	if not started and (#run.counters == 0 or changed) and os.getenv("MAMECREDITS_POWER_CYCLED")
		and os.getenv("MAMECREDITS_MODE") ~= "verify" then
		result.reason = #run.counters == 0 and not next(run.excluded) and "no_reaction" or "no_start"
		save(result)
		softReset()
		run.text               = true
		run.counters, run.boot = findCounters(run.list, run.coin, run.excluded, true)
		started, changed       = startFirst(run)
	end
	if #run.counters == 0 then
		result.reason = next(run.excluded) and "no_start" or "no_reaction"
		return result
	end
	local candidates            = started and started.paid or run.counters
	local chosen                = candidates[1]
	if started and chosen.encoding == "text" and os.getenv("MAMECREDITS_MODE") ~= "verify" then
		widen(chosen, run.coin, run.boot, run.excluded)
	end
	local cpu, space, address   = location(chosen)
	result.cpu, result.space    = cpu, space
	result.address, result.size = string.format("%x", address), chosen.size
	result.encoding             = chosen.encoding
	result.max_credits          = chosen.limit and Search.decode(chosen.limit, chosen.encoding) or ""
	result.coins_per_credit     = chosen.spacing .. "/" .. chosen.credits
	result.candidates           = #candidates
	-- No credit spent: the coin joined the player (profile=coin), Start missed, or coins buy health or time
	-- (profile=extend, an override after review).
	if not started and not changed and chosen.spacing == 1 and joins(chosen, run.coin, run.boot) then
		result.status, result.reason, result.method, result.profile = "success", "", run.method, "coin"
		return result
	end
	if not started then
		result.reason = changed and "no_start" or "no_spend"
		return result
	end
	result.profile = run.counters[1].autoStart and "press_timer" or "press"
	-- Saved as each player is proven: a run the time cap ends keeps them.
	result.status, result.reason, result.method = "success", "partial", run.method
	if not startOthers(run, result, chosen, coins, started) then
		result.status, result.reason, result.method = "found", "implausible", nil
		return result
	end
	-- Every coinage switch at 1 coin 1 credit: player 1's slot reading other is a misread counter (pballoon), unless the
	-- counter steps N a credit and the start costs N (bounty). Other slots may have no switch (scobra's 1/3).
	local inserted, credited = result.coins_per_credit:match("^(%d+)/(%d+)")
	if priced and os.getenv("MAMECREDITS_MODE") ~= "verify" and inserted
		and not (inserted == "1" and started.cost % tonumber(credited) == 0) then
		result.status, result.reason, result.method = "found", "coinage_mismatch", nil
		return result
	end
	result.reason = ""
	return result
end

local worker = coroutine.create(function()
	local ok, result = xpcall(discover, debug.traceback)
	if not ok then
		print("discover.lua: " .. result)
		result = {status = "error", reason = "script"}
	end
	report(result)
end)

local function frame()
	if coroutine.status(worker) == "suspended" then
		assert(coroutine.resume(worker))
	end
end

if emu.add_machine_frame_notifier then
	subscription = emu.add_machine_frame_notifier(frame)
else
	emu.register_frame(frame)
end

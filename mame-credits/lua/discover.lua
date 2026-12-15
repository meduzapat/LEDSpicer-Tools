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

-- Per-set settings from config/tuning.txt, "name=value,...".
local tuning = {}
for name, value in (os.getenv("MAMECREDITS_TUNING") or ""):gmatch("([%w_]+)=(%d+)") do
	tuning[name] = tonumber(value)
end

-- Emulated seconds.
local IDLE         = 1.0  -- quiet window that exposes self changing bytes
local HOLD         = 0.1  -- coin switch closed
local SETTLE       = 1.0  -- after the coin, before reading the result
local COIN_LATE    = 3.0  -- more for a coin that credited nothing yet
local START_HOLD   = 0.5  -- start button pressed; shorter presses are missed (tmnt)
local START_SETTLE = 3.0  -- after the start button, before reading the result
local BOOT_MAX     = tuning.boot or 90 -- coins inserted until a counter is confirmed, also after a reset
-- Boot without coins on a power cycled run, or on every run when tuned: games counting coins during boot
-- may sit at their credit limit when it ends and take no more, even after a soft reset (altbeast).
local QUIET_BOOT = tuning.quiet_boot or 30
-- Longer than the time Search's MAX_SPACING coins take: slow timers that look like
-- "+1 every few coins" change in it.
local LONG_IDLE = 10

local CONFIRM_CHANGES = 3  -- credit steps a candidate needs to count as found
local ENCODE_CREDITS  = 10 -- credit count that separates BCD (0x10) from binary (0x0a)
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

-- Whether a bank has memory selected: reading one without crashes MAME (bfcobra, multigam), and
-- selecting its own entry again fails only then.
local function isSelected(bank)
	local current = bank.entry
	return pcall(function() bank.entry = current end)
end

-- Whether a map entry reads RAM: plain RAM, or a selected bank the CPU can write (phoenix maps its RAM as
-- a bank; ROM banks take no writes). Banks are keyed by their last tag component.
local function isRam(entry, banks)
	local write = entry.write.handlertype
	return entry.read.handlertype == "ram"
		or (entry.read.handlertype == "bank" and write ~= "none" and write ~= "nop" and write ~= "unmap"
			and isSelected(banks[entry.read.tag:match("[^:]+$")]))
end

-- Bytes first..last (0 based) of a share, as read_range gives a space's.
local function shareBytes(share, first, last)
	local parts = {}
	for from = first, last, 4096 do
		local bytes = {}
		for offset = from, math.min(from + 4095, last) do
			bytes[#bytes + 1] = share:read_u8(offset)
		end
		parts[#parts + 1] = string.char(table.unpack(bytes))
	end
	return table.concat(parts)
end

-- Bytes compared to tell whether a memory mapper moved a share away from its mapped address.
local SAMPLE = 64

-- Largest share read from Lua, byte by byte: bigger ones (I/O board buffers, flash, graphics; ksys573 has a
-- 32 MB one) would stall every snapshot and hold no credit counter. Mapped ones are still read through the space.
local SHARE_MAX = 0x100000

-- Largest device byte array searched: chip RAM holding credits is small (suratk's K052109: 24 KB); bigger
-- items are flash and ROM copies (rdft: 2 MB of sound flash) that ran a full run out of memory.
local ITEM_MAX = 0x10000

-- Largest RAM range scanned: every snapshot copies it, several are held at once, and one run on a board
-- with hundreds of megabytes reached 9 GB. Counters live in small work RAM, not in PC-class main memory.
local REGION_MAX = 0x4000000

-- Space name prefix of a device byte array: "item:<item name>".
local ITEM = "item:"

local function isItem(space)
	return space:sub(1, #ITEM) == ITEM
end

-- The main CPU: :maincpu, else the first CPU of the device tree (draco's is :cdp1802, racedriv's
-- :mainpcb:maincpu; rimrockn lists its sound CPU first).
local function mainCpu()
	if machine.devices[":maincpu"] then
		return ":maincpu"
	end
	for tag, device in pairs(machine.devices) do
		if device.state and device.spaces["program"] then
			return tag
		end
	end
end

-- Whether a device has an address space: one without keeps its memory in save state items only.
local function hasSpaces(device)
	for _ in pairs(device.spaces) do
		return true
	end
	return false
end

-- A device's space names, program first then by name: pairs() order changes per run, and RAM that both
-- program and opcodes map (Sega System 1: flicky, wboy) belongs to the space reached first.
local function spaceNames(spaces)
	local names = {}
	for name in pairs(spaces) do
		names[#names + 1] = name
	end
	table.sort(names, function(a, b)
		if (a == "program") ~= (b == "program") then
			return a == "program"
		end
		return a < b
	end)
	return names
end

-- Readable RAM of every address space into `list`, each share once (`used` by tag).
-- A map names shares relative to the device owning the map, so shares match by their last tag part.
-- A memory mapper (System 16B/18: Sega 315-5195) moves shares at runtime: a mapped share is read through
-- the space while a sample of it matches the share, through the share once it does not.
local function spaceRegions(list, used, main)
	local shares, banks = {}, {}
	for tag, share in pairs(machine.memory.shares) do
		shares[tag:match("[^:]+$")] = {tag = tag, share = share}
	end
	for tag, bank in pairs(machine.memory.banks) do
		banks[tag:match("[^:]+$")] = bank
	end
	for tag, device in pairs(machine.devices) do
		local spaces = device.spaces
		for _, name in ipairs(spaceNames(spaces)) do
			local space = spaces[name]
			for _, entry in ipairs(space.map.entries) do
				local held = entry.share and shares[entry.share:match("[^:]+$")]
				if isRam(entry, banks) and not (held and used[held.tag]) and entry.address_end - entry.address_start < REGION_MAX then
					-- Shares are counted in bytes: only a byte addressed space (shift 0) lines up with them
					-- (tickee's TMS34010 addresses bits).
					if held and (held.share.size > SHARE_MAX or space.shift ~= 0) then
						used[held.tag], held = true, nil
					end
					local first, last = entry.address_start, entry.address_end
					local region      = {
						cpu = tag, space = name, first = first, last = last,
						rank = (tag == main and 0 or 2) + (entry.write.handlertype == "ram" and 0 or 1),
						read = function() return space:read_range(first, last, 8) end,
						peek = function(offset) return space:read_u8(first + offset - 1) end,
					}
					-- A word addressed space (Cinematronics: barrier keeps its credits in the low byte of a word)
					-- reads only the high byte per address: its words are read whole and its bytes numbered
					-- low byte first, address = word * 2 + half.
					if space.shift == -1 then
						region.first, region.last = first * 2, last * 2 + 1
						region.read = function() return space:read_range(first, last, 16) end
						region.peek = function(offset)
							local word = space:read_u16(first + (offset - 1) // 2)
							return offset % 2 == 1 and word & 0xff or word >> 8
						end
					end
					if held then
						used[held.tag] = true
						local share, size = held.share, math.min(held.share.size, last - first + 1)
						region.shareTag = held.tag
						-- Compares the bytes around offset (0 based); a ROM bank over part of the range (williams)
						-- differs only there.
						region.isMoved  = function(offset)
							local from = math.max(0, offset - SAMPLE // 2)
							local to   = math.min(size, from + SAMPLE) - 1
							return space:read_range(first + from, first + to, 8) ~= shareBytes(share, from, to)
						end
						region.read = function()
							return region.isMoved(0) and shareBytes(share, 0, size - 1) or space:read_range(first, first + size - 1, 8)
						end
						region.peek = function(offset) return share:read_u8(offset - 1) end
					end
					list[#list + 1] = region
				end
			end
		end
	end
end

-- Memory devices keep outside every address space, read through their save state items into `list`.
-- RAM devices: memory a CPU installs at startup instead of mapping it (main RAM of the PlayStation based
-- boards: ZN, Namco System 11/12, System 573), read like cheatfind does. A RAM device is known by its items:
-- other devices may also be called "ram" (bfcobra, multigam crashed).
-- With `items`, byte arrays of devices without an address space too: Konami tilemap chips hold rackemup's and
-- suratk's credits, reached by the CPU through handlers. Items named after a tag are memory shares, read apart.
-- With `runtime` (no RAM in any address map), arrays larger than chip RAM of every device: RAM a device installs
-- while running (Eagle's VRC4373: m_ram, m_simm), in words read in host byte order.
local function deviceRegions(list, main, items, runtime)
	for tag, device in pairs(machine.devices) do
		if device.items["0/m_pointer"] and device.items["0/m_size"] then
			local size  = emu.item(device.items["0/m_size"]):read(0)
			local block = emu.item(device.items["0/m_pointer"])
			if size <= REGION_MAX then
				list[#list + 1] = {
					cpu = tag, space = "ram", first = 0, last = size - 1, rank = tag:sub(1, #main + 1) == main .. ":" and 0 or 2,
					read = function() return block:read_block(0, size) end,
					peek = function(offset) return block:read(offset - 1) end,
				}
			end
		elseif (items and not hasSpaces(device)) or runtime then
			for name, index in pairs(device.items) do
				local item  = emu.item(index)
				local bytes = item.count * item.size
				local chip  = items and item.size == 1 and bytes <= ITEM_MAX
				if (chip or (runtime and bytes > ITEM_MAX and bytes <= REGION_MAX)) and not name:find(":", 1, true) then
					list[#list + 1] = {
						cpu = tag, space = ITEM .. name, first = 0, last = bytes - 1, rank = 3,
						read = function() return item:read_block(0, bytes) end,
						peek = function(offset)
							return (item:read((offset - 1) // item.size) >> (8 * ((offset - 1) % item.size))) & 0xff
						end,
					}
				end
			end
		end
	end
end

-- Every readable region: address spaces, devices, then shares no space maps (rank 4).
local function regions(items)
	local list, used, main = {}, {}, mainCpu()
	spaceRegions(list, used, main)
	deviceRegions(list, main, items, #list == 0)
	for tag, share in pairs(machine.memory.shares) do
		if not used[tag] and share.size <= SHARE_MAX then
			list[#list + 1] = {
				cpu = tag, space = "share", first = 0, last = share.size - 1, rank = 4, shareTag = tag,
				read = function() return shareBytes(share, 0, share.size - 1) end,
				peek = function(offset) return share:read_u8(offset - 1) end,
			}
		end
	end
	return list
end

-- Where a counter is reported: its CPU address, or its share and offset when a mapper moved the share.
local function location(found)
	local region = found.region
	if region.isMoved and region.isMoved(found.address - region.first) then
		return region.shareTag, "share", found.address - region.first
	end
	return region.cpu, region.space, found.address
end

-- A counter's location as one key.
local function where(found)
	return string.format("%s,%s,%x", location(found))
end

-- Collects first: snapshots of large RAM are tens of megabytes each, and the incremental collector lets
-- old ones pile up to gigabytes over parallel runs.
local function snapshot(list)
	collectgarbage()
	local snap = {}
	for index, region in ipairs(list) do
		snap[index] = region.read()
	end
	return snap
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
	wait(SETTLE)
end

local function isDigit(byte)
	return byte >= 1 and byte <= 9
end

-- A found counter: where it is and how it counts, nil for a digit without tens (a display digit
-- cycling 0-9) or a scaled counter off the main CPU (sound CPUs count coin sounds in parts: ninjakd2a).
-- A "digits" counter has wrapped past 9, so its tens digit is the neighbour holding 1-9:
-- before it (address = tens, "digits") or after it ("digits_le").
local function newCounter(list, candidate, state)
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
	if found.encoding == "digits" then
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
	local ones = Search.decode(found.region.peek(found.offset), found.encoding)
	return found.tens and found.region.peek(found.tens) * 10 + ones or ones
end

-- Most plausible first: plain before scaled, fewest credits per coin pattern (coinage defaults to 1 coin,
-- 1 credit), then the region rank, then the lowest address.
local function sort(counters)
	table.sort(counters, function(a, b)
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

-- Coins until bytes step like a credit counter, leaving out the `excluded` locations; returns them sorted
-- and the seconds the game took to count credits (its boot time, at most).
local function findCounters(list, coin, excluded)
	local search   = Search.new()
	local before   = snapshot(list)
	local began    = emu.time()
	local deadline = began + BOOT_MAX

	local function idle(seconds)
		wait(seconds)
		local quiet = snapshot(list)
		search:idle(before, quiet, CONFIRM_CHANGES)
		before = quiet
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
		local counters = {}
		for _, entry in ipairs(search:confirmed(CONFIRM_CHANGES)) do
			counters[#counters + 1] = newCounter(list, entry.candidate, entry.state)
		end
		return sort(kept(counters, excluded))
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
		if not leader or value(leader) >= ENCODE_CREDITS or emu.time() > limit then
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
			end
			return found
		end
	end
end

-- Coins until a hinted counter confirms the way the search confirms one, searching its byte alone (the ones
-- digit of a digits pair); sets its coinage. Losing credits in the long idle is a start timer (auto start).
local function confirms(found, coin)
	local search, deadline = Search.new(), emu.time() + BOOT_MAX
	local function byte()
		return {string.char(found.region.peek(found.offset))}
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
	if not state then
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
		if added == 0 then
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

-- Presses each of `player`'s start inputs, in up to START_ROUNDS rounds, until counters lose credits; returns
-- {token, cost, paid} (the input, the credits it took, the counters that paid) or nil, and whether any press
-- changed a counter. A press adds no credits: a counter that rises follows the inputs (sound, coin totals) and
-- is `excluded`.
local function start(counters, player, excluded)
	local inputs, changed = startInputs(player), false
	for round = 1, START_ROUNDS do
		if round > 1 then
			wait(START_PAUSE)
		end
		for _, input in ipairs(inputs) do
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
				return {token = token(input[1]), cost = cost, paid = paid}, true
			end
		end
	end
	return nil, changed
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
		started, changed = start(run.counters, 1, run.excluded)
		run.counters     = kept(run.counters, run.excluded)
		if #run.counters == 0 and again then
			softReset()
			run.counters, run.boot = findCounters(run.list, run.coin, run.excluded)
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
				for _, found in ipairs(findCounters(run.list, coins[player], run.excluded)) do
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
			and start(counters, player, run.excluded)
		local counter = started and started.paid[1] or counters[1]
		-- A dead slot (avsp's default 2 players, 1 chute: COIN2 credits nothing): player 1's counter and coin.
		if not started and counter ~= chosen then
			softReset()
			started = ready({chosen}, run.coin, START_CREDITS, run.boot, run.excluded)
				and start({chosen}, player, run.excluded)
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
	local result = {status = "found", freeplay = "none", lockout_suspected = "no"}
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
	if #run.counters == 0 then
		result.reason = next(run.excluded) and "no_start" or "no_reaction"
		return result
	end
	local candidates            = started and started.paid or run.counters
	local chosen                = candidates[1]
	local cpu, space, address   = location(chosen)
	result.cpu, result.space    = cpu, space
	result.address, result.size = string.format("%x", address), chosen.size
	result.encoding             = chosen.encoding
	result.max_credits          = chosen.limit and Search.decode(chosen.limit, chosen.encoding) or ""
	result.coins_per_credit     = chosen.spacing .. "/" .. chosen.credits
	result.candidates           = #candidates
	-- No credit spent: Start missed, or coins buy health or time (profile=extend, an override after review).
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

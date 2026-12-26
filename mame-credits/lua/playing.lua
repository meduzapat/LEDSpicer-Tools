-- Playing pass for one set with a proven credit counter, run by MAME through -autoboot_script.
-- Finds the byte that tells a game being played from attract mode: still in attract, another still value early in
-- play, back to the attract value when the game ends by itself, twice. Writes key=value lines to $MAMECREDITS_OUT
-- and exits MAME.

-- MAME runs the autoboot script again on every machine reset; the first run owns the probe.
if MAMECREDITS_STARTED then
	return
end
MAMECREDITS_STARTED = true

local here     = debug.getinfo(1, "S").source:match("^@(.-)[^/]*$")
local Search   = dofile(here .. "search.lua")
local Regions  = dofile(here .. "regions.lua")
local settings = dofile(here .. "settings.lua")
local patterns = dofile(here .. "patterns.lua")

-- Per-set settings from config/tuning.txt, "name=value,...".
local tuning = {}
for name, value in (os.getenv("MAMECREDITS_TUNING") or ""):gmatch("([%w_]+)=([^,]+)") do
	tuning[name] = tonumber(value) or value
end

-- Per player, "|" separated: the coins that buy its game, their slot, and the input that starts it (none for
-- profile=coin). A second player without a start plays as player 1.
local function players(name)
	local list = {}
	for value in ((os.getenv(name) or "") .. "|"):gmatch("([^|]*)|") do
		list[#list + 1] = value
	end
	return list
end
local COINS, SLOTS, STARTS = players("MAMECREDITS_COINS"), players("MAMECREDITS_SLOTS"), players("MAMECREDITS_START")

-- Emulated seconds.
local BOOT         = tuning.boot or 60 -- before the attract samples
local ATTRACT      = 120 -- attract samples, long enough for a full attract cycle on most games
local ATTRACT_STEP = 4
local HOLD         = 0.1 -- coin switch closed
local COIN_GAP     = 0.5
local START_HOLD   = 0.5 -- shorter presses are missed (tmnt)
local START_GAP    = 2.0 -- a second press for games showing a screen first
local READY        = 3   -- after the coins, before the start: the game shows its credit
local PLAY_FIRST   = 12  -- after the coin: early play samples, once the game began (tmnt takes ~12 s), before a
local PLAY_LAST    = 26  -- game without input ends (galaxian: 35 s)
local PLAY_STEP    = 2
local QUIET        = 90  -- game over: no candidate came back for this long after one did
local GAME_MAX     = 720 -- a game that has not ended by then is not waited for
local STEADY       = 30  -- most the two games' ends may differ: a game without input plays out the same way
local COUNT_STEP   = 4   -- most seconds between two steps of a continue countdown (ga2: 3.3)
local COUNT_STEPS  = 3   -- steps down that make a countdown
local COUNT_MAX    = 0x30
local CONTINUE_END = 30  -- most seconds from the continue countdown's last step to the game's end (ga2: 20)
local COUNT_REGION = 0x100000 -- largest region searched for a countdown, work RAM rather than boards' memory

-- Most bytes of a region that may move in attract, or change from attract to play: past it the region is screen or
-- sound memory, and a table of every offset in it took gigabytes per run (beatmania's 16 MB boards).
local MOVED_MAX = 0x40000

local machine = manager.machine
local ioport  = machine.ioport

-- Frame subscription (MAME 0.254+); report() referencing it keeps it from being collected, which unsubscribes.
local subscription

local function report(values)
	local file = assert(io.open(os.getenv("MAMECREDITS_OUT"), "w"))
	for _, name in ipairs({"status", "reason", "cpu", "space", "address", "idle", "playing", "continue", "ended", "candidates"}) do
		if values[name] then
			file:write(name, "=", tostring(values[name]), "\n")
		end
	end
	file:close()
	if subscription then
		subscription:unsubscribe()
	end
	machine:exit()
end

-- Every field with the token: boards with modes declare a field per mode (gmgalax).
local function field(name)
	local fields = {}
	for _, port in pairs(ioport.ports) do
		for _, candidate in pairs(port.fields) do
			if ioport:input_type_to_token(candidate.type, candidate.player) == name then
				fields[#fields + 1] = candidate
			end
		end
	end
	assert(fields[1], name .. ": no such input")
	return fields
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

-- Buys and starts a player's game; the time of its coin, and with `list` the regions as the game waits for its
-- start: a byte already at its playing value then tells a credit, not a game (ddragon2, ga2).
local function play(player, list)
	local coined = emu.time()
	local coin   = field(SLOTS[player])
	for _ = 1, tonumber(COINS[player]) do
		press(coin, HOLD)
		wait(COIN_GAP)
	end
	local ready
	if STARTS[player] ~= "" then
		if list then
			wait(READY)
			ready = Regions.snapshot(list)
		end
		local start = field(STARTS[player])
		press(start, START_HOLD)
		wait(START_GAP)
		press(start, START_HOLD)
	end
	return coined, ready
end

local function peek(candidate)
	return candidate.region.peek(candidate.offset)
end

-- Bytes still through the attract samples; per region, offsets that moved are true, false for a region where more
-- than MOVED_MAX did.
local function attract(list)
	local first, moved, count = Regions.snapshot(list), {}, {}
	for index in ipairs(list) do
		moved[index], count[index] = {}, 0
	end
	for _ = ATTRACT_STEP, ATTRACT, ATTRACT_STEP do
		wait(ATTRACT_STEP)
		local snap = Regions.snapshot(list)
		for index in ipairs(list) do
			local changed = moved[index] and Search.diff(first[index], snap[index], MOVED_MAX)
			for _, offset in ipairs(changed or {}) do
				if not moved[index][offset] then
					moved[index][offset], count[index] = true, count[index] + 1
				end
			end
			if not changed or count[index] > MOVED_MAX then
				moved[index] = false
			end
		end
	end
	return first, moved
end

-- Bytes still in attract that hold another still value through the early play samples, and had not taken it while
-- the game waited for its start.
local function earlyPlay(list, idle, moved, coined, ready)
	wait(coined + PLAY_FIRST - emu.time())
	local candidates, snap = {}, Regions.snapshot(list)
	for index, region in ipairs(list) do
		local changed = moved[index] and Search.diff(idle[index], snap[index], MOVED_MAX)
		for _, offset in ipairs(changed or {}) do
			if not moved[index][offset] and not (ready and ready[index]:byte(offset) == snap[index]:byte(offset)) then
				candidates[#candidates + 1] = {
					region = region, offset = offset, address = region.first + offset - 1,
					idle = idle[index]:byte(offset), playing = snap[index]:byte(offset),
				}
			end
		end
	end
	while emu.time() < coined + PLAY_LAST and candidates[1] do
		wait(PLAY_STEP)
		local still = {}
		for _, candidate in ipairs(candidates) do
			if peek(candidate) == candidate.playing then
				still[#still + 1] = candidate
			end
		end
		candidates = still
	end
	return candidates
end

-- Display memory: screen bytes that hold still in attract and in play (galaxian's videoram, CPS gfxram).
local DISPLAY = {"video", "vram", "gfx", "tile", "palette"}

local function isDisplay(region)
	local name = (region.shareTag or ""):match("[^:]*$"):lower()
	for _, pattern in ipairs(DISPLAY) do
		if name:find(pattern) then
			return true
		end
	end
	return false
end

-- Work RAM of the main CPU, outside display memory, as it is in play: a continue countdown is 0 there.
local function countRegions(list)
	local regions = {}
	for _, region in ipairs(list) do
		if not isDisplay(region) and region.last - region.first < COUNT_REGION then
			regions[#regions + 1] = {region = region, play = region.read(), track = {}}
		end
	end
	return regions
end

-- Bytes 0 in play stepping down once every few seconds, followed once a second: a countdown that ran COUNT_STEPS
-- steps or more joins `ran` with the time of its last step when it stops.
local function countdowns(regions, ran)
	local now = emu.time()
	for _, counted in ipairs(regions) do
		local bytes = counted.region.read()
		local track = {}
		for _, offset in ipairs(Search.diff(counted.play, bytes, math.huge)) do
			local value, seen = bytes:byte(offset), counted.track[offset]
			if counted.play:byte(offset) == 0 and value <= COUNT_MAX then
				if seen and value == seen.value - 1 and now - seen.at <= COUNT_STEP then
					track[offset] = {value = value, steps = seen.steps + 1, at = now}
				elseif seen and value == seen.value then
					track[offset] = seen
				else
					track[offset] = {value = value, steps = 0, at = now}
				end
			end
		end
		for offset, seen in pairs(counted.track) do
			if not (track[offset] and track[offset].steps > seen.steps) and track[offset] ~= seen and seen.steps >= COUNT_STEPS then
				ran[#ran + 1] = {region = counted.region, offset = offset, address = counted.region.first + offset - 1, at = seen.at}
			end
		end
		counted.track = track
	end
end

-- Follows the candidates once a second until the game ends; the ones back in attract carry the second they came
-- back since the coin under `game`. Ends QUIET seconds after the last one came back, or at GAME_MAX. Returns the
-- candidates back in attract and the countdowns that ran out.
local function follow(candidates, coined, game, regions)
	local last, ran = nil, {}
	while emu.time() < coined + GAME_MAX and not (last and emu.time() - last >= QUIET) do
		wait(1)
		countdowns(regions, ran)
		local now = emu.time()
		for _, candidate in ipairs(candidates) do
			if peek(candidate) ~= candidate.idle then
				candidate[game] = nil
			elseif not candidate[game] then
				candidate[game] = math.floor(now - coined)
				last            = now
			end
		end
	end
	local back = {}
	for _, candidate in ipairs(candidates) do
		if candidate[game] then
			back[#back + 1] = candidate
		end
	end
	return back, ran
end

-- The continue: the countdown of `ran` that ran out last within CONTINUE_END before the game ended, the lowest
-- address of those.
local function counter(ran, ended)
	local found
	for _, countdown in ipairs(ran) do
		if countdown.at <= ended + 1 and countdown.at >= ended - CONTINUE_END and (not found
			or countdown.at > found.at or countdown.at == found.at and countdown.address < found.address) then
			found = countdown
		end
	end
	return found
end

-- Keeps the candidates `prefer` accepts, all when it accepts none.
local function narrow(candidates, prefer)
	local kept = {}
	for _, candidate in ipairs(candidates) do
		if prefer(candidate) then
			kept[#kept + 1] = candidate
		end
	end
	return kept[1] and kept or candidates
end

-- The game state byte: outside display memory, then small values (mode numbers), then the
-- lowest address: games keep their mode near the start of work RAM (tmnt 60001, gijoe 180001, simpsons 4800).
-- Bytes of a game's intro come back earlier and share more of their timing than the mode byte (gijoe), so
-- timing does not choose.
local function pick(candidates)
	candidates = narrow(candidates, function(c) return not isDisplay(c.region) end)
	candidates = narrow(candidates, function(c) return c.idle <= 0x0f and c.playing <= 0x0f end)
	table.sort(candidates, function(a, b) return a.address < b.address end)
	return candidates[1]
end

-- The continue countdowns as "cpu,space,address", per player "|" separated; one shared by both players is one.
local function continues(one, two, second)
	local where = function(found) return found and Regions.where(found) or "" end
	if second == 1 or where(one) == where(two) or not (one or two) then
		return where(one or two)
	end
	return where(one) .. "|" .. where(two)
end

-- The main CPU's memory: sound CPUs latch commands that change with the game's mode and its countdowns (ssriders
-- :audiocpu, cyberbal2p :jsa:cpu).
local function mainRegions()
	local list = {}
	for _, region in ipairs(Regions.list(false)) do
		if region.rank <= 1 then
			list[#list + 1] = region
		end
	end
	return list
end

local function probe()
	-- The settings the credit data was found with.
	if select(2, settings(tuning.dip, os.getenv("MAMECREDITS_SHAPE") or "", patterns.coin1[1])) then
		machine:soft_reset()
	end
	wait(BOOT)
	local list          = mainRegions()
	local idle, moved   = attract(list)
	local coined, ready = play(1, list)
	local candidates    = earlyPlay(list, idle, moved, coined, ready)
	if not candidates[1] then
		return {status = "found", reason = "no_candidates"}
	end
	local first, firstCoined = nil, coined
	candidates, first = follow(candidates, coined, "first", countRegions(list))
	if not candidates[1] then
		return {status = "found", reason = "no_end", candidates = 0}
	end
	-- The second game, player 2's when it has a start: the bytes leave attract again early in play, and come back. A
	-- byte of player 1's alone stays in attract (ga2).
	local second = STARTS[2] and STARTS[2] ~= "" and 2 or 1
	coined       = play(second)
	wait(coined + PLAY_LAST - emu.time())
	local left = {}
	for _, candidate in ipairs(candidates) do
		if peek(candidate) == candidate.playing then
			left[#left + 1] = candidate
		end
	end
	if not left[1] then
		return {status = "found", reason = second == 2 and "per_player" or "unconfirmed", candidates = 0}
	end
	local ran
	candidates, ran = follow(left, coined, "second", countRegions(list))
	if not candidates[1] then
		return {status = "found", reason = "unconfirmed", candidates = 0}
	end
	-- Bytes that came back at unrelated times follow something else than the game's end (tharrier 661/73).
	local steady = {}
	for _, candidate in ipairs(candidates) do
		if math.abs(candidate.first - candidate.second) <= STEADY then
			steady[#steady + 1] = candidate
		end
	end
	if not steady[1] then
		return {status = "found", reason = "unsteady", candidates = #candidates}
	end
	candidates = steady
	local chosen              = pick(candidates)
	local cpu, space, address = Regions.location(chosen)
	local one, two            = counter(first, firstCoined + chosen.first), counter(ran, coined + chosen.second)
	return {
		status = "success", reason = "", cpu = cpu, space = space, address = string.format("%x", address),
		idle = string.format("%x", chosen.idle), playing = string.format("%x", chosen.playing),
		continue = continues(one, two, second), ended = chosen.first .. "/" .. chosen.second, candidates = #candidates,
	}
end

local worker = coroutine.create(function()
	local ok, result = xpcall(probe, debug.traceback)
	if not ok then
		print("playing.lua: " .. result)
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

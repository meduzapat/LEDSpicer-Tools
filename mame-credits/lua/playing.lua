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

-- Coins that buy player 1's game, and the input that starts it (none for profile=coin).
local COINS = tonumber(os.getenv("MAMECREDITS_COINS"))
local START = os.getenv("MAMECREDITS_START") or ""

-- Emulated seconds.
local BOOT         = tuning.boot or 60 -- before the attract samples
local ATTRACT      = 120 -- attract samples, long enough for a full attract cycle on most games
local ATTRACT_STEP = 4
local HOLD         = 0.1 -- coin switch closed
local COIN_GAP     = 0.5
local START_HOLD   = 0.5 -- shorter presses are missed (tmnt)
local START_GAP    = 2.0 -- a second press for games showing a screen first
local PLAY_FIRST   = 12  -- after the coin: early play samples, once the game began (tmnt takes ~12 s), before a
local PLAY_LAST    = 26  -- game without input ends (galaxian: 35 s)
local PLAY_STEP    = 2
local QUIET        = 90  -- game over: no candidate came back for this long after one did
local GAME_MAX     = 720 -- a game that has not ended by then is not waited for
local STEADY       = 30  -- most the two games' ends may differ: a game without input plays out the same way

-- Most bytes of a region that may move in attract, or change from attract to play: past it the region is screen or
-- sound memory, and a table of every offset in it took gigabytes per run (beatmania's 16 MB boards).
local MOVED_MAX = 0x40000

local machine = manager.machine
local ioport  = machine.ioport

-- Frame subscription (MAME 0.254+); report() referencing it keeps it from being collected, which unsubscribes.
local subscription

local function report(values)
	local file = assert(io.open(os.getenv("MAMECREDITS_OUT"), "w"))
	for _, name in ipairs({"status", "reason", "cpu", "space", "address", "idle", "playing", "ended", "candidates"}) do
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

-- Buys and starts player 1's game; the time of its coin.
local function play()
	local coined = emu.time()
	local coin   = field("COIN1")
	for _ = 1, COINS do
		press(coin, HOLD)
		wait(COIN_GAP)
	end
	if START ~= "" then
		local start = field(START)
		press(start, START_HOLD)
		wait(START_GAP)
		press(start, START_HOLD)
	end
	return coined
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

-- Bytes still in attract that hold another still value through the early play samples.
local function earlyPlay(list, idle, moved, coined)
	wait(coined + PLAY_FIRST - emu.time())
	local candidates, snap = {}, Regions.snapshot(list)
	for index, region in ipairs(list) do
		local changed = moved[index] and Search.diff(idle[index], snap[index], MOVED_MAX)
		for _, offset in ipairs(changed or {}) do
			if not moved[index][offset] then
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

-- Follows the candidates once a second until the game ends; the ones back in attract carry the second they came
-- back since the coin under `game`. Ends QUIET seconds after the last one came back, or at GAME_MAX.
local function follow(candidates, coined, game)
	local last
	while emu.time() < coined + GAME_MAX and not (last and emu.time() - last >= QUIET) do
		wait(1)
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
	return back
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

-- The game state byte: main CPU first, then outside display memory, then small values (mode numbers), then the
-- lowest address: games keep their mode near the start of work RAM (tmnt 60001, gijoe 180001, simpsons 4800).
-- Bytes of a game's intro come back earlier and share more of their timing than the mode byte (gijoe), so
-- timing does not choose.
local function pick(candidates)
	candidates = narrow(candidates, function(c) return c.region.rank <= 1 end)
	candidates = narrow(candidates, function(c) return not isDisplay(c.region) end)
	candidates = narrow(candidates, function(c) return c.idle <= 0x0f and c.playing <= 0x0f end)
	table.sort(candidates, function(a, b) return a.address < b.address end)
	return candidates[1]
end

local function probe()
	-- The settings the credit data was found with.
	if select(2, settings(tuning.dip, os.getenv("MAMECREDITS_SHAPE") or "", patterns.coin1[1])) then
		machine:soft_reset()
	end
	wait(BOOT)
	local list        = Regions.list(false)
	local idle, moved = attract(list)
	local coined      = play()
	local candidates  = earlyPlay(list, idle, moved, coined)
	if not candidates[1] then
		return {status = "found", reason = "no_candidates"}
	end
	candidates = follow(candidates, coined, "first")
	if not candidates[1] then
		return {status = "found", reason = "no_end", candidates = 0}
	end
	-- The second game: the bytes leave attract again early in play, and come back.
	coined = play()
	wait(coined + PLAY_LAST - emu.time())
	local left = {}
	for _, candidate in ipairs(candidates) do
		if peek(candidate) == candidate.playing then
			left[#left + 1] = candidate
		end
	end
	candidates = follow(left, coined, "second")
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
	return {
		status = "success", reason = "", cpu = cpu, space = space, address = string.format("%x", address),
		idle = string.format("%x", chosen.idle), playing = string.format("%x", chosen.playing),
		ended = chosen.first .. "/" .. chosen.second, candidates = #candidates,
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

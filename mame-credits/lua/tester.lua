-- Plugin test for one set, run by MAME through -autoboot_script next to the coinop plugin.
-- Connects to the plugin as its client and does what a tester does at the cabinet. The run for player 1 boots, puts
-- a coin in one slot after the other, then buys and starts player 1 (profile pool: and puts a coin in during play);
-- a run for another player only buys and starts that player, from its own power up: a game in play takes no other
-- start in many games, and a soft reset does not always end it (robby). The timer run (profile press_timer) buys
-- player 1's start and waits for the game to start by itself. Appends every plugin line and every step to $MAMECREDITS_EVENTS as
-- "<emulated seconds> <line>" (steps as "@<step>"); the launcher judges them. Writes key=value lines to
-- $MAMECREDITS_OUT (players: the header's, for the launcher to run the others) and exits MAME. "@press" marks a
-- start press inside a step.

-- MAME runs the autoboot script again on every machine reset; the first run owns the test.
if MAMECREDITS_STARTED then
	return
end
MAMECREDITS_STARTED = true

local here     = debug.getinfo(1, "S").source:match("^@(.-)[^/]*$")
local settings = dofile(here .. "settings.lua")

-- Per-set settings from config/tuning.txt, "name=value,...".
local tuning = {}
for name, value in (os.getenv("MAMECREDITS_TUNING") or ""):gmatch("([%w_]+)=([^,]+)") do
	tuning[name] = tonumber(value) or value
end

local PORT    = assert(tonumber(os.getenv("MAMECREDITS_PORT")), "MAMECREDITS_PORT")
-- "boot", a player's number, or "timer".
local RUN     = os.getenv("MAMECREDITS_RUN") or "1"
local PLAYER  = tonumber(RUN) or 1
local PROFILE = os.getenv("MAMECREDITS_PROFILE") or ""

-- Emulated seconds.
local HEADER_MAX   = 30  -- the plugin's header after connecting
local BOOT         = tuning.boot or 20 -- before the first coin: games ignore coins while they boot
local QUIET        = 3   -- and no credits line for this long: boot garbage is over
local QUIET_MAX    = 60
local HOLD         = 0.1 -- coin switch closed
local COIN_GAP     = 1.0
local COIN_LATE    = 3.0 -- after a slot's last coin, for a credit that shows late
local START_HOLD   = 0.5 -- shorter presses are missed (tmnt)
local START_SETTLE = 2.5
local START_ROUNDS = 8   -- a press may only leave an info screen (toki) or open a menu (cyberbal2p: ~12 s)
local COINS_MAX    = 12  -- coins into one slot before giving up on a credit or a paid price
local TIMER_MAX    = tuning.timer or 60 -- a paid start left alone until the game starts by itself
local IN_PLAY      = 5   -- after the start, before a coin during play

local machine = manager.machine
local ioport  = machine.ioport
local events  = assert(io.open(os.getenv("MAMECREDITS_EVENTS"), "a"))

-- Frame subscription (MAME 0.254+); report() referencing it keeps it from being collected, which unsubscribes.
local subscription

local function log(line)
	events:write(string.format("%.2f %s\n", emu.time(), line))
end

-- A step begins: marked in the events, the screen saved for whoever reads a failure.
local function step(name)
	log("@" .. name)
	machine.video:snapshot()
end

local function report(values)
	events:close()
	local file = assert(io.open(os.getenv("MAMECREDITS_OUT"), "w"))
	for _, name in ipairs({"status", "reason", "players"}) do
		file:write(name, "=", values[name] or "", "\n")
	end
	file:close()
	if subscription then
		subscription:unsubscribe()
	end
	machine:exit()
end

-- The plugin's client. Never closes and never writes after hi: MAME dies writing to a closed connection
-- (PROTOCOL.md), and the plugin's socket closes with MAME.
local socket, pending = nil, ""
local header, credits, started

-- Reads the plugin's lines; the header and the last credits are kept, `started` counts per player.
local function receive()
	pending = pending .. socket:read(256)
	for line in pending:gmatch("([^\n]*)\n") do
		log(line)
		local fact, value = line:match("^(%S+) ?(.*)$")
		if fact == "rom" then
			header = line
		elseif fact == "credits" then
			credits = {}
			for count in value:gmatch("%d+") do
				credits[#credits + 1] = tonumber(count)
			end
		elseif fact == "started" then
			started[tonumber(value)] = (started[tonumber(value)] or 0) + 1
		end
	end
	pending = pending:match("[^\n]*$")
end

local function wait(seconds)
	local target = emu.time() + seconds
	while emu.time() < target do
		coroutine.yield()
	end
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

-- The header's "<input>:<player>" list of `key` in order, {} when absent.
local function list(key)
	local entries = {}
	for input, player in (header:match(" " .. key .. "=(%S+)") or ""):gmatch("([^,:]+):(%d+)") do
		entries[#entries + 1] = {input = input, player = tonumber(player)}
	end
	return entries
end

-- The players the machine is set up for, logged as "machine starts=<start inputs> players=<setting>": a players DIP's
-- setting (gijoe: 2 or 4 on the same board), empty without one. -listxml gives only the most (and 1 for alternating
-- games: defender).
local function logMachine()
	local starts, count, players = {}, 0, ""
	for _, port in pairs(ioport.ports) do
		for name, candidate in pairs(port.fields) do
			local token = ioport:input_type_to_token(candidate.type, candidate.player)
			if token:match("^START%d+$") and not starts[token] then
				starts[token] = true
				count         = count + 1
			end
			local switch = name:lower()
			if candidate.type_class == "dipswitch" and (switch == "players" or switch == "number of players" or switch:match("^max%a* players$")) then
				-- "2", "4 Players", "1 To 4", "2P": the last number.
				players = candidate.settings[candidate.user_value]:match("(%d+)%D*$") or ""
			end
		end
	end
	log(string.format("machine starts=%d players=%s", count, players))
end

-- Credits that `player` can spend: its own counter, or the shared one.
local function creditsOf(player)
	return credits and (credits[#credits > 1 and player or 1]) or 0
end

local function creditsText()
	return credits and table.concat(credits, ",") or ""
end

-- Waits for boot garbage to end: BOOT seconds, then until no credits line came for QUIET seconds.
local function settle()
	wait(BOOT)
	local deadline = emu.time() + QUIET_MAX
	local last
	repeat
		last = creditsText()
		wait(QUIET)
	until creditsText() == last or emu.time() > deadline
end

-- Coins `slot` until `done()` holds, COINS_MAX at most.
local function coin(slot, done)
	local input = field(slot.input)
	for _ = 1, COINS_MAX do
		press(input, HOLD)
		wait(COIN_GAP)
		if done() then
			break
		end
	end
	wait(COIN_LATE)
end

-- Slot that buys `player`'s start: its own, else the shared slot in its position (5, 6 for players 1, 2), else the first.
local function slotOf(player, slots)
	for _, slot in ipairs(slots) do
		if slot.player == player then
			return slot
		end
	end
	return slots[player] or slots[1]
end

local function test()
	-- A seed in another mode booted in it: start over in the preferred one (mk's Coinage Source in CMOS).
	if select(2, settings(tuning.dip, "", nil)) then
		machine:soft_reset()
	end
	-- A power cycled set boots once to set up its NVRAM, saved when MAME exits; the tests start from it.
	if RUN == "boot" then
		wait(BOOT)
		return report({status = "done"})
	end
	local deadline = emu.time() + HEADER_MAX
	repeat
		local file = emu.file("", 3)
		if not file:open("socket.127.0.0.1:" .. PORT) then
			socket = file
		end
		coroutine.yield()
	until socket or emu.time() > deadline
	if not socket then
		return report({status = "error", reason = "no_plugin"})
	end
	socket:write("hi\n")
	started = {}
	while not header and emu.time() < deadline do
		coroutine.yield()
	end
	if not header then
		return report({status = "error", reason = "no_header"})
	end
	logMachine()
	settle()
	step("boot")
	local slots      = list("coin")
	local coinStarts = header:find(" begin=coin") ~= nil
	local prices     = {}
	for price in (header:match(" price=(%S+)") or ""):gmatch("%d+") do
		prices[#prices + 1] = tonumber(price)
	end
	local inputs, players = {}, {}
	for _, begin in ipairs(coinStarts and {{player = 1}} or list("begin")) do
		if not inputs[begin.player] then
			inputs[begin.player]  = begin.input
			players[#players + 1] = begin.player
		end
	end
	if RUN == "1" then
		for index, slot in ipairs(slots) do
			step("coin" .. index)
			local before, starts = creditsText(), started[1]
			coin(slot, function() return not credits or creditsText() ~= before or started[1] ~= starts end)
		end
	end
	local starts, slot = started[PLAYER], slotOf(PLAYER, slots)
	-- Without a counter (extend) one coin buys the join; a price the coin tests already paid needs none.
	local price = math.max(prices[PLAYER] or 0, 1)
	local function buy()
		if not credits or creditsOf(PLAYER) < price then
			coin(slot, function() return not credits or creditsOf(PLAYER) >= price end)
		end
	end
	if RUN == "timer" then
		step("timer")
		buy()
		local deadline = emu.time() + TIMER_MAX
		while started[PLAYER] == starts and emu.time() < deadline do
			coroutine.yield()
		end
	else
		step("start" .. PLAYER)
		if coinStarts then
			coin(slot, function() return started[PLAYER] ~= starts end)
		else
			buy()
			local start = field(inputs[PLAYER])
			for _ = 1, START_ROUNDS do
				log("@press")
				press(start, START_HOLD)
				wait(START_SETTLE)
				if started[PLAYER] ~= starts then
					break
				end
			end
		end
		-- A pool game turns a coin during play into lives at once: started again.
		if PROFILE == "pool" and RUN == "1" and started[PLAYER] ~= starts then
			wait(IN_PLAY)
			step("pool")
			coin(slot, function() return true end)
		end
	end
	step("end")
	report({status = "done", players = table.concat(players, ",")})
end
local worker = coroutine.create(test)

local function frame()
	if socket then
		receive()
	end
	if coroutine.status(worker) == "suspended" then
		assert(coroutine.resume(worker))
	end
end

if emu.add_machine_frame_notifier then
	subscription = emu.add_machine_frame_notifier(frame)
else
	emu.register_frame(frame)
end

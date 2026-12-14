-- Credit counter search, independent of MAME: works on RAM snapshots.
-- A snapshot is a list of strings, one per scanned region.
-- A candidate is a byte that stays still while idle and repeats the credits each coin adds every `spacing`
-- coins: the coinage is `spacing` coins for `credits` credits, also when the coins add unequal steps
-- (2 coins 3 credits: +1 +2; 3 coins 4 credits: +1 +1 +2).
-- Encodings: binary, packed BCD, or one decimal digit per byte ("digit", wraps 9 -> 0 into a
-- neighbouring tens byte).

local Search = {}
Search.__index = Search

-- Bytes compared at once when looking for changes.
local CHUNK = 64

-- Longest coin pattern expected; a candidate that does not step again within it is dropped.
local MAX_SPACING = 4
Search.MAX_SPACING = MAX_SPACING

-- Memory bounds for boards with tens of megabytes of RAM, where coins may change millions of bytes:
-- a region changing more bytes than CHANGED_MAX in one coin seeds nothing for that coin, and seeding
-- stops at CANDIDATES_MAX candidates (about 150 MB of Lua tables).
local CHANGED_MAX    = 2000000
local CANDIDATES_MAX = 1000000

-- Highest credits per step expected, also the most a start may take.
local MAX_STEP = 9
Search.MAX_STEP = MAX_STEP

-- Highest binary step per credit of a scaled counter: games with fractional coinage count credits in
-- parts (thndrx2 adds 12 per credit); 60 covers every coinage of up to 6 coins or credits.
local MAX_UNIT = 60

-- Offsets (1 based) where two equally long strings differ, nil when more than `limit` do.
function Search.diff(a, b, limit)
	local changed = {}
	for first = 1, #a, CHUNK do
		local last = first + CHUNK - 1
		if a:sub(first, last) ~= b:sub(first, last) then
			for offset = first, math.min(last, #a) do
				if a:byte(offset) ~= b:byte(offset) then
					if #changed == limit then
						return nil
					end
					changed[#changed + 1] = offset
				end
			end
		end
	end
	return changed
end

function Search.isBcd(value)
	return value & 0x0f <= 9 and value >> 4 <= 9
end

function Search.bcdDecode(value)
	return (value >> 4) * 10 + (value & 0x0f)
end

-- "any" (binary and BCD both explain every step seen), "bcd", "digits" or "bin" for an encoding set.
function Search.encodingName(encoding)
	return encoding.bin and encoding.bcd and "any" or encoding.bcd and "bcd" or encoding.digit and "digits" or "bin"
end

-- The binary step per credit of a scaled encoding ("bin/12"), nil for any other encoding.
function Search.unit(name)
	return tonumber(name:match("^bin/(%d+)$"))
end

-- Credits a byte holds under an encoding name.
function Search.decode(value, name)
	return name == "bcd" and Search.bcdDecode(value) or value // (Search.unit(name) or 1)
end

local function step(credits, most)
	return credits >= 0 and credits <= (most or MAX_STEP) and credits or nil
end

-- Credits one coin added per encoding, 0 to MAX_STEP (binary: MAX_UNIT, a scaled counter's credit), nil
-- when the encoding cannot explain old -> new (0x09 -> 0x10 is 7 in binary, 1 in BCD). Binary never wraps:
-- a boot RAM test clearing 0xff to 0x00 (crush) is no coin, and as one it rules out BCD for good.
local STEPS = {
	bin   = function(old, new) return step(new - old, MAX_UNIT) end,
	bcd   = function(old, new)
		return Search.isBcd(old) and Search.isBcd(new) and step(Search.bcdDecode(new) - Search.bcdDecode(old)) or nil
	end,
	digit = function(old, new) return old <= 9 and new <= 9 and (new - old) % 10 or nil end,
}

-- Encodings in the order a counter reports them when more than one explains its steps.
local PREFERRED = {"bcd", "bin", "digit"}

-- A candidate keeps its last bytes, newest lowest, enough for the step MAX_SPACING coins back.
local HISTORY = (1 << (8 * (MAX_SPACING + 2))) - 1

-- Every pattern length still possible, one bit per length.
local LENGTHS = (1 << MAX_SPACING) - 1

-- Credits the coin `back` coins before the latest one added, under an encoding.
local function added(name, history, back)
	return STEPS[name](history >> (8 * (back + 1)) & 0xff, history >> (8 * back) & 0xff)
end

function Search.new()
	return setmetatable({candidates = {}}, Search)
end

local function key(region, offset)
	return region << 32 | offset
end

function Search.split(candidate)
	return candidate >> 32, candidate & 0xffffffff
end

-- Whether old -> new loses credits under one of the encodings still possible.
local function loses(encoding, old, new)
	local lost = {
		bin   = old - new,
		bcd   = Search.isBcd(new) and Search.bcdDecode(old) - Search.bcdDecode(new),
		digit = new <= 9 and old - new,
	}
	for name in pairs(encoding) do
		if lost[name] and lost[name] > 0 and lost[name] <= MAX_STEP then
			return true
		end
	end
	return false
end

-- The shortest pattern a candidate repeated at least once: sets its coins (`spacing`) and the credits they add,
-- and keeps the encodings that fit it (0x07 0x08 0x09 0x10: BCD +1 each, binary only as a longer pattern).
-- A pattern adds 1 to MAX_STEP credits as evenly as its coins allow, its steps one apart at most (3 coins
-- 4 credits: +1 +1 +2): a byte toggling between two values adds 10 as digits, tiles step +1 +3 (spinlbrk),
-- one restarted after an auto start may not have stepped again yet. A binary byte adding more each coin is a scaled counter,
-- one credit per coin in `unit` parts.
local function coinage(state)
	for length = 1, MAX_SPACING do
		local bit = 1 << (length - 1)
		if state.coins >= 2 * length then
			for _, name in ipairs(PREFERRED) do
				if (state.encoding[name] or 0) & bit ~= 0 then
					local credits, low, high = 0, math.huge, 0
					for back = 0, length - 1 do
						local gained = added(name, state.history, back)
						credits, low, high = credits + gained, math.min(low, gained), math.max(high, gained)
					end
					local scaled = credits > MAX_STEP and length == 1 and name == "bin"
					if credits >= 1 and (credits <= MAX_STEP or scaled) and high - low <= 1 then
						for other, lengths in pairs(state.encoding) do
							state.encoding[other] = lengths & bit ~= 0 and lengths or nil
						end
						state.spacing, state.credits, state.unit = length, scaled and 1 or credits, scaled and credits or nil
						return true
					end
				end
			end
		end
	end
	-- After an auto start the history starts over and the coinage found before stands until it repeats.
	return state.spacing ~= nil and state.coins < 2 * state.spacing
end

-- Drops candidates that changed without input, except a candidate stepped `changes` times that lost
-- credits: the game started by itself (a start timer ran out) and the candidate is marked autoStart.
-- A candidate's `encoding` maps each encoding still possible to the pattern lengths it still fits.
function Search:idle(before, after, changes)
	for candidate, state in pairs(self.candidates) do
		local region, offset = Search.split(candidate)
		local new = after[region]:byte(offset)
		if before[region]:byte(offset) ~= new then
			if state.changes >= changes and coinage(state) and loses(state.encoding, state.value, new) then
				-- Its coinage stays; the history starts over at the new value.
				state.value, state.autoStart, state.history, state.coins = new, true, new, 0
			else
				self.candidates[candidate] = nil
			end
		end
	end
end

-- Adds every byte that stepped credits and is not a candidate yet, within the memory bounds. The seeding step
-- only starts the history: it may be a boot clear or a reset (term2 drops 4 -> 0 before counting from 0).
function Search:seed(before, after)
	local count = self:count()
	for region = 1, #before do
		for _, offset in ipairs(Search.diff(before[region], after[region], CHANGED_MAX) or {}) do
			local candidate = key(region, offset)
			local old, new  = before[region]:byte(offset), after[region]:byte(offset)
			local credits   = STEPS.bin(old, new) or STEPS.bcd(old, new) or STEPS.digit(old, new)
			if credits and credits > 0 and not self.candidates[candidate] then
				if count == CANDIDATES_MAX then
					return
				end
				self.candidates[candidate] = {
					value = new, history = new, coins = 0, still = 0, changes = 1,
					encoding = {bin = LENGTHS, bcd = LENGTHS, digit = LENGTHS},
				}
				count = count + 1
			end
		end
	end
end

-- Applies one coin: advances or drops candidates, then seeds new ones. A pattern length stays possible while
-- each coin adds what the coin that many coins before it added.
-- `coins` counts the coins since seeding, each with its step in `history`.
function Search:coin(before, after)
	for candidate, state in pairs(self.candidates) do
		local region, offset = Search.split(candidate)
		local new = after[region]:byte(offset)
		state.history = (state.history << 8 | new) & HISTORY
		state.coins   = state.coins + 1
		state.still   = new == state.value and state.still + 1 or 0
		state.changes = new == state.value and state.changes or state.changes + 1
		for name, lengths in pairs(state.encoding) do
			local credits = added(name, state.history, 0)
			for length = 1, MAX_SPACING do
				if not credits or (state.coins > length and added(name, state.history, length) ~= credits) then
					lengths = lengths & ~(1 << (length - 1))
				end
			end
			state.encoding[name] = lengths ~= 0 and lengths or nil
		end
		-- A confirmed coinage that no longer fits is a counter that stopped (credit limit) or none at all.
		local fits = not state.spacing and next(state.encoding) ~= nil
		for _, lengths in pairs(state.encoding) do
			fits = fits or lengths & (1 << (state.spacing - 1)) ~= 0
		end
		-- A dropped candidate keeps its last value: the credit limit when it stopped by wrapping (term2: 4 -> 0).
		if state.still == MAX_SPACING or not fits then
			self.candidates[candidate] = nil
		else
			state.value = new
		end
	end
	self:seed(before, after)
end

function Search:count()
	local count = 0
	for _ in pairs(self.candidates) do
		count = count + 1
	end
	return count
end

-- Candidates that stepped at least `changes` times and repeated their pattern, as a list of {candidate, state}.
function Search:confirmed(changes)
	local list = {}
	for candidate, state in pairs(self.candidates) do
		if state.changes >= changes and coinage(state) then
			list[#list + 1] = {candidate = candidate, state = state}
		end
	end
	return list
end

-- Shallow copy of the candidate states, to undo coins that hit the credit limit.
function Search:save()
	local copy = {}
	for candidate, state in pairs(self.candidates) do
		copy[candidate] = {
			value = state.value, history = state.history, coins = state.coins, still = state.still, changes = state.changes,
			spacing = state.spacing, credits = state.credits, unit = state.unit, autoStart = state.autoStart, limit = state.limit,
			encoding = {bin = state.encoding.bin, bcd = state.encoding.bcd, digit = state.encoding.digit},
		}
	end
	return {candidates = copy}
end

function Search:restore(saved)
	self.candidates = saved.candidates
end

return Search

-- Readable memory of the running machine as regions: address spaces, RAM devices, device byte arrays and
-- shares. A region reads all its bytes (`read`) or one, 1 based (`peek`).

local machine = manager.machine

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

-- Williams/Midway sound boards: their CPUs latch sound commands that step with the coin sound, never credits
-- (trog, nbajamr1, shimpactl1); the main CPU counts them.
local SOUND_BOARDS = {"^:cvsd:", "^:adpcm:", "^:narcsnd:", "^:dcs:"}

local function isSoundBoard(tag)
	for _, pattern in ipairs(SOUND_BOARDS) do
		if tag:find(pattern) then
			return true
		end
	end
	return false
end

-- Sound CPUs: a byte there steps with the coin sound and falls with the start sound (nbapbp :audiocpu 10ba57).
-- Some boards count coins only there (Atari System 1/2), so only a main CPU counter rules them out.
local SOUND_CPUS = {"audiocpu$", "soundcpu$"}

local function isSoundCpu(tag)
	for _, pattern in ipairs(SOUND_CPUS) do
		if tag:find(pattern) then
			return true
		end
	end
	return false
end

-- Save state item names of battery backed memory.
local BATTERY = {"cmos", "nvram"}

local function isBattery(name)
	name = name:lower()
	for _, word in ipairs(BATTERY) do
		if name:find(word, 1, true) then
			return true
		end
	end
	return false
end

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
		local spaces = isSoundBoard(tag) and {} or device.spaces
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
-- Always: battery backed arrays a driver keeps outside every map, in words of any size, ranked like shares (Williams
-- Y-unit: m_cmos_ram, 16 bit words behind handlers, holds smashtv's credits).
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
		elseif not isSoundBoard(tag) then
			for name, index in pairs(device.items) do
				local item    = emu.item(index)
				local bytes   = item.count * item.size
				local battery = isBattery(name) and bytes <= ITEM_MAX
				local chip    = items and (runtime or not hasSpaces(device)) and item.size == 1 and bytes <= ITEM_MAX
				local large   = runtime and bytes > ITEM_MAX and bytes <= REGION_MAX
				if (battery or chip or large) and not name:find(":", 1, true) then
					list[#list + 1] = {
						cpu = tag, space = ITEM .. name, first = 0, last = bytes - 1, rank = battery and 4 or 3,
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
		if not used[tag] and share.size <= SHARE_MAX and not isSoundBoard(tag) then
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

return {list = regions, location = location, where = where, snapshot = snapshot, isItem = isItem, isSoundCpu = isSoundCpu}

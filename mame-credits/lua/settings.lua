-- DIP settings a set is profiled with, set before anything runs: the set's "dip" tuning ("<switch>:<setting>", "_"
-- for spaces), then patterns.prefer for the switches it leaves. The data then holds for these settings only, so they
-- are reported as "port/mask=setting;..." for the plugin to compare with the live ones.
-- Then the widest machine ("port/mask=value;..." in decimal, from the launcher) on the switches still left: the most
-- players and coin slots, not reported, as the counters do not depend on them.
-- Then the coinage switches left (patterns.dips coinage and coin_<slot>) at the setting named by `pricing`
-- (the first of its patterns a setting matches: patterns.coin1, 1 coin 1 credit, the profiling base; a verify run of a
-- whole credit counter tries patterns.coin2 first, as a byte stepping with every coin event is none), when any; not
-- reported, as the plugin reads the credits the game counts whatever its pricing.

local here     = debug.getinfo(1, "S").source:match("^@(.-)[^/]*$")
local patterns = dofile(here .. "patterns.lua")

-- Sets them; returns their references (empty when none apply), whether any setting changed and whether every coinage
-- switch, one at least, took the setting of pricing's first pattern.
return function(tuned, shape, pricing)
	local rules = {}
	if tuned then
		local switch, setting = tuned:gsub("_", " "):lower():match("^([^:]+):(.+)$")
		rules[#rules + 1] = {switch = switch, setting = setting, exact = true}
	end
	for _, rule in ipairs(patterns.prefer) do
		rules[#rules + 1] = {switch = rule[1], setting = rule[2]}
	end
	local function matches(text, pattern, exact)
		text = text:lower()
		return exact and text == pattern or not exact and text:find(pattern) ~= nil
	end
	local list, set, changed = {}, {}, false
	for _, port in pairs(manager.machine.ioport.ports) do
		for name, switch in pairs(port.fields) do
			for _, rule in ipairs(switch.type_class == "dipswitch" and rules or {}) do
				if matches(name, rule.switch, rule.exact) and not set[switch] then
					local wanted
					for value, setting in pairs(switch.settings) do
						if matches(setting, rule.setting, rule.exact) then
							wanted = value
						end
					end
					assert(wanted, name .. ": no setting " .. rule.setting)
					changed           = changed or switch.user_value ~= wanted
					switch.user_value = wanted
					list[#list + 1]   = string.format("%s/%x=%s", port.tag, switch.mask, switch.settings[wanted])
					set[switch]       = true
				end
			end
		end
	end
	for tag, mask, value in shape:gmatch("([^;/]+)/(%d+)=(%d+)") do
		for _, switch in pairs(manager.machine.ioport.ports[tag].fields) do
			if switch.mask == tonumber(mask) and not set[switch] then
				changed           = changed or switch.user_value ~= tonumber(value)
				switch.user_value = tonumber(value)
			end
		end
	end
	local priced
	for _, port in pairs(manager.machine.ioport.ports) do
		for name, switch in pairs(port.fields) do
			if switch.type_class == "dipswitch" and not set[switch] and (name:lower():match("^coinage$") or name:lower():match("^coin [a-d1-4]$")) then
				local wanted, first
				for index, pattern in ipairs(pricing) do
					for value, setting in pairs(switch.settings) do
						if not wanted and setting:lower():match(pattern) then
							wanted, first = value, index == 1
						end
					end
				end
				priced = (priced == nil or priced) and first == true
				if wanted then
					changed           = changed or switch.user_value ~= wanted
					switch.user_value = wanted
				end
			end
		end
	end
	table.sort(list)
	return table.concat(list, ";"), changed, priced == true
end

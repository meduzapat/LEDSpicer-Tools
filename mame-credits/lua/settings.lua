-- DIP settings a set is profiled with, set before anything runs: the set's "dip" tuning ("<switch>:<setting>", "_"
-- for spaces), then patterns.prefer for the switches it leaves. The data then holds for these settings only, so they
-- are reported as "port/mask=setting;..." for the plugin to compare with the live ones.

local here     = debug.getinfo(1, "S").source:match("^@(.-)[^/]*$")
local patterns = dofile(here .. "patterns.lua")

-- Sets them; returns their references (empty when none apply) and whether any setting changed.
return function(tuned)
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
	table.sort(list)
	return table.concat(list, ";"), changed
end

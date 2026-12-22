-- Lower case Lua patterns for DIP switch names and settings, by capability.
-- Built from MAME's own strings: the shared DEF_STR table (src/emu/ioport.cpp) and the
-- variants drivers spell themselves; excludes are look-alikes with another meaning.
return {
	freeplay = {
		include = {"free ?play", "^free$"},
		exclude = {"freeze", "free game", "for free"},
	},
	off   = {"^off$", "^no$"},
	-- Settings profiled with, {switch, setting}: Midway's CMOS coinage stops at boot for a key press and keeps its
	-- credits where no counter is readable (mk: only the on-screen text counts them).
	prefer = {
		{"^coinage source$", "^dipswitch$"},
	},
	coin1 = {"^1 coins?/1 credits?$"},
	coin2 = {"^2 coins?/1 credits?$"},
	-- Switches reported at launch, by kind; a capture in a pattern names the coin slot ("%1" in the kind).
	dips = {
		{kind = "coinage", "^coinage$"},
		{kind = "coin_%1", "^coin ([a-d1-4])$"},
		{kind = "cabinet", "^cabinet$", "^cabinet type$"},
		{kind = "coin_slots", "^coin slots?$", "^coin chutes?$", "^coin mechanism$"},
		{kind = "players", "^players$", "^number of players$", "^maximum players$", "^play mode$"},
	},
}

MILESTONE ?= M1
.PHONY: acceptance test live discovery
acceptance test:
	@test "$(MILESTONE)" = M1 || test "$(MILESTONE)" = M2 || test "$(MILESTONE)" = M3 || test "$(MILESTONE)" = M4 || test "$(MILESTONE)" = M5 || test "$(MILESTONE)" = M6 || test "$(MILESTONE)" = M7 || test "$(MILESTONE)" = M8 || test "$(MILESTONE)" = M9 || test "$(MILESTONE)" = M10
	@if command -v php >/dev/null 2>&1; then php tests/acceptance/run.php "$(MILESTONE)"; else docker run --rm -v "$(CURDIR):/repo:ro" -w /repo php:8.4-cli-bookworm php tests/acceptance/run.php "$(MILESTONE)"; fi
live:
	@if [ "$(MILESTONE)" = M10 ] || [ "$(MILESTONE)" = M9 ]; then sh tests/acceptance/m9-m10-live.sh all; elif [ "$(MILESTONE)" = M5 ]; then sh tests/acceptance/m5.sh; elif [ "$(MILESTONE)" = M4 ]; then sh tests/acceptance/m4.sh; elif [ "$(MILESTONE)" = M3 ]; then sh tests/acceptance/m3.sh; elif [ "$(MILESTONE)" = M2 ]; then sh tests/acceptance/m2.sh; else tests/acceptance/live.sh; fi
discovery:
	@python3 tests/acceptance/discover.py

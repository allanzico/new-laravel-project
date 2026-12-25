checks = build quality fix test test-integration schedule-list schedule-run schedule-status schedule-logs
ifneq ($(wildcard scripts/test-api.php),)
checks += test-api
endif
ifneq ($(wildcard scripts/test-reverb.php),)
checks += test-reverb
endif
ifneq ($(wildcard scripts/browser),)
checks += test-browser
endif
.DEFAULT_GOAL := dev
.PHONY: dev reload down security preview preview-down test-deployment test-rollback env-check env-diff env-backup env-restore $(checks)
$(checks):
	@sh scripts/dev $@
dev:
	@sh scripts/dev up
reload:
	@sh scripts/dev reload
down:
	@sh scripts/dev down
security:
	@sh scripts/security/scan.sh
preview:
	@sh scripts/preview.sh
preview-down:
	@sh scripts/preview.sh down
test-deployment:
	@sh scripts/release/rehearse.sh deployment
test-rollback:
	@sh scripts/release/rehearse.sh rollback
env-check env-diff env-backup env-restore:
	@sh scripts/deploy/env.sh $@

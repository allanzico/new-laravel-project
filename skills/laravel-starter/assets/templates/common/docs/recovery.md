# Recovery and Launch Qualification

This project runs encrypted database and upload-manifest backups independently of the application scheduler (`scripts/backup/run.sh`) and verifies restores in isolated containers (`scripts/restore/test.sh` and `scripts/restore/verify.php`) with public routes and outbound jobs disabled.

## Launch qualification requirements

1. Passing release image scan (`make security`, `.starter/release.json` `eligible_for_promotion=true`).
2. Passing zero-downtime deployment and rollback rehearsals (`make test-deployment`, `make test-rollback`).
3. Passing isolated restore test verifying sample records, encrypted values, and every referenced upload object in `manifest.json`.
4. Separate backup storage credentials (`BACKUP_ACCESS_KEY_ID`, `BACKUP_SECRET_ACCESS_KEY`) excluded from web and worker containers.

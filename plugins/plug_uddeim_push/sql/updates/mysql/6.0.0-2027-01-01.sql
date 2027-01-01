ALTER TABLE `#__uddeim_push` ADD COLUMN `signaled` datetime DEFAULT NULL;
ALTER TABLE `#__uddeim_push` ADD COLUMN `status` smallint NOT NULL DEFAULT 0;

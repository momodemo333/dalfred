-- Dalfred: write actions the agent asked for and the user has not confirmed yet.
-- A write tool never runs on the model's say-so: the call is recorded here,
-- shown to the user by the interface, and runs only once the user confirmed it.
CREATE TABLE llx_dalfred_pending_action(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer DEFAULT 1 NOT NULL,
	fk_user integer NOT NULL,
	thread_id varchar(64) NOT NULL,
	tool_name varchar(128) NOT NULL,
	args_hash varchar(64) NOT NULL,
	args_json mediumtext NULL,
	status varchar(16) DEFAULT 'pending' NOT NULL,
	date_creation datetime NOT NULL,
	date_decision datetime NULL
) ENGINE=innodb;

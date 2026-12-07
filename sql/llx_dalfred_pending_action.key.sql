ALTER TABLE llx_dalfred_pending_action ADD INDEX idx_dalfred_pending_action_thread (fk_user, thread_id, status);

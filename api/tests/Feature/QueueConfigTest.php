<?php

// With Redis, a job queued inside a transaction would otherwise run before the commit, or survive a rollback.
it('queues Redis jobs only after the database commit', function () {
    expect(config('queue.connections.redis.after_commit'))->toBeTrue();
});

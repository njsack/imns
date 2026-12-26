<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Visitor sessions live in the database. PHP's own files sit in 16 MB of memory
 * in production, which a few thousand bots can fill.
 * The id is stored hashed, so a copy of the database cannot be used to take
 * over a session.
 */

// seconds without a visit; logins last longer, see login.php
const SESSION_LIFE = 7200;
// seconds before an unchanged session is written again
const SESSION_REST = 300;

final class DbSessions implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface {
    private string $lock = '';
    // the session that was read, and when it was last written
    private array $was = ['', ''];
    private function key(string $id): string {
        return hash('sha256', $id);
    }
    public function open(string $path, string $name): bool {
        if (random_int(1, 100) === 1) {
            $this->gc(0);
        }
        return true;
    }
    public function read(string $id): string|false {
        // One request at a time per visitor, so a captcha cannot be used twice
        // at once.
        $this->unlock();
        $lock = 'imns_s_' . substr($this->key($id), 0, 40);
        if (val('SELECT GET_LOCK(?, 15)', [$lock])) {
            $this->lock = $lock;
        }
        $r = row(
            'SELECT data, seen_at FROM sessions WHERE id=? AND seen_at>?',
            [$this->key($id), now(-SESSION_LIFE)],
        );
        $this->was = $r ? [$id, $r['seen_at']] : ['', ''];
        return $r['data'] ?? '';
    }
    public function write(string $id, string $data): bool {
        q('REPLACE INTO sessions (id, data, seen_at) VALUES (?,?,?)', [
            $this->key($id),
            $data,
            now(),
        ]);
        return true;
    }
    /** PHP calls this instead of write() when the session did not change. */
    public function updateTimestamp(string $id, string $data): bool {
        if ($this->was[0] === $id && $this->was[1] > now(-SESSION_REST)) {
            return true;
        }
        return $this->write($id, $data);
    }
    public function validateId(string $id): bool {
        return (bool) val('SELECT 1 FROM sessions WHERE id=? AND seen_at>?', [
            $this->key($id),
            now(-SESSION_LIFE),
        ]);
    }
    public function destroy(string $id): bool {
        q('DELETE FROM sessions WHERE id=?', [$this->key($id)]);
        return true;
    }
    public function gc(int $life): int|false {
        return q('DELETE FROM sessions WHERE seen_at<? LIMIT 20000', [
            now(-SESSION_LIFE),
        ])->rowCount();
    }
    public function close(): bool {
        $this->unlock();
        return true;
    }
    private function unlock(): void {
        if ($this->lock !== '') {
            val('SELECT RELEASE_LOCK(?)', [$this->lock]);
            $this->lock = '';
        }
    }
}

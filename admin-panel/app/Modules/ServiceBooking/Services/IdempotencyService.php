<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Makes "create a booking" / "take a payment" safe to retry. The client sends a key; the first request does the work
 * and stores its answer; a repeat with the same key and the same input gets that same answer (no second booking);
 * the same key with different input is refused.
 */
class IdempotencyService
{
    private const TTL_HOURS = 24;

    /**
     * @param callable():array{status:int,body:array} $work
     * @return array{status:int,body:array,replayed:bool}
     */
    public function run(string $scope, string $key, ?int $userId, array $input, callable $work): array
    {
        $hash = hash('sha256', json_encode($this->canonical($input)));

        $existing = DB::table('service_idempotency_keys')->where('scope', $scope)->where('key', $key)->first();
        if ($existing && $existing->expires_at < now()->toDateTimeString()) {
            DB::table('service_idempotency_keys')->where('id', $existing->id)->delete(); // an expired key can be reused
            $existing = null;
        }
        if ($existing) {
            return $this->replay($existing, $hash, $userId);
        }

        try {
            $id = DB::table('service_idempotency_keys')->insertGetId([
                'scope' => $scope, 'key' => $key, 'user_id' => $userId, 'request_hash' => $hash,
                'expires_at' => now()->addHours(self::TTL_HOURS), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // another request with the same key won the race between our read and our insert
            $existing = DB::table('service_idempotency_keys')->where('scope', $scope)->where('key', $key)->first();
            if ($existing) {
                return $this->replay($existing, $hash, $userId);
            }
            throw RuleViolation::coded('REQUEST_IN_PROGRESS', 'This request is already being processed.');
        }

        try {
            $result = $work();
        } catch (\Throwable $e) {
            // a refused or failed attempt must not burn the key: the client may correct the input and retry
            DB::table('service_idempotency_keys')->where('id', $id)->delete();
            throw $e;
        }

        DB::table('service_idempotency_keys')->where('id', $id)->update([
            'status_code' => $result['status'], 'response' => json_encode($result['body']), 'updated_at' => now(),
        ]);

        return $result + ['replayed' => false];
    }

    private function replay(object $row, string $hash, ?int $userId): array
    {
        if ($row->request_hash !== $hash || (int) $row->user_id !== (int) $userId) {
            throw RuleViolation::coded('IDEMPOTENCY_KEY_REUSED', 'This idempotency key was already used with a different request.');
        }
        if ($row->response === null) {
            throw RuleViolation::coded('REQUEST_IN_PROGRESS', 'This request is already being processed.');
        }

        return ['status' => (int) $row->status_code, 'body' => json_decode($row->response, true), 'replayed' => true];
    }

    /** Same content in a different key order hashes the same. */
    private function canonical(array $input): array
    {
        ksort($input);
        foreach ($input as $k => $v) {
            if (is_array($v)) {
                $input[$k] = $this->canonical($v);
            }
        }

        return $input;
    }
}

<?php

namespace App\Services;

class AssistantToolRetryService
{
    public function run(callable $callback, int $attempts = 2): mixed
    {
        $last = null;
        for ($attempt = 1; $attempt <= max(1, $attempts); $attempt++) {
            try {
                $result = $callback($attempt);
                if ($result !== null && $result !== [] && $result !== false) {
                    return $result;
                }
                $last = $result;
            } catch (\Throwable $exception) {
                $last = $exception;
            }
        }

        if ($last instanceof \Throwable) {
            throw $last;
        }

        return $last;
    }
}

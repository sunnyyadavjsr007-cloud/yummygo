<?php

namespace App\Services;

use App\Models\AssistantOrderDraft;

class AssistantConfidenceEngine
{
    public function scoreIntent(array $slots, array $candidates = [], ?AssistantOrderDraft $draft = null): float
    {
        $score = 0.38;
        if (! empty($slots['intent'])) {
            $score += 0.15;
        }
        if (! empty($slots['food_query'])) {
            $score += 0.20;
        }
        if (! empty($slots['raw_message'])) {
            $score += 0.04;
        }
        if (! empty($slots['language'])) {
            $score += 0.03;
        }
        if ($draft && ($draft->items ?? []) !== []) {
            $score += 0.12;
        }
        if ($draft && in_array($draft->commerce_state, ['menu_selection', 'cart_building', 'payment_selection', 'confirmation_required'], true)) {
            $score += 0.06;
        }
        if (count($candidates) === 1) {
            $score += 0.20;
        } elseif (count($candidates) > 1) {
            $score += 0.08;
        }

        return min(0.99, round($score, 2));
    }

    public function actionAllowed(float $confidence, string $risk = 'safe'): bool
    {
        if ($risk === 'hard') {
            return false;
        }
        if ($confidence >= 0.90) {
            return true;
        }

        return $risk === 'low' && $confidence >= 0.70;
    }

    public function band(float $confidence): string
    {
        if ($confidence >= 0.90) {
            return 'high';
        }
        if ($confidence >= 0.70) {
            return 'medium';
        }

        return 'low';
    }
}

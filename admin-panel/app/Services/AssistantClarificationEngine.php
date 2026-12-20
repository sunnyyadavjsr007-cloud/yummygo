<?php

namespace App\Services;

class AssistantClarificationEngine
{
    public function menuQuestion(array $candidates, string $language): array
    {
        $options = collect($candidates)
            ->take(3)
            ->map(fn ($card) => [
                'id' => $card['id'] ?? null,
                'label' => $card['name'] ?? 'Item',
                'restaurant' => data_get($card, 'restaurant.name'),
                'price' => $card['price'] ?? null,
            ])
            ->values()
            ->all();

        $labels = collect($options)->pluck('label')->implode(', ');

        return [
            'type' => 'menu_choice',
            'slot' => 'menu_item',
            'question' => $language === 'hi'
                ? "Kaunsa chahiye: {$labels}?"
                : "Which one would you like: {$labels}?",
            'options' => $options,
        ];
    }

    public function slotQuestion(string $slot, string $language): array
    {
        $questions = [
            'address' => [
                'en' => 'Which saved address should I deliver to?',
                'hi' => 'Delivery kis saved address par bheju?',
            ],
            'order_type' => [
                'en' => 'Should this be delivery or takeaway?',
                'hi' => 'Delivery chahiye ya takeaway?',
            ],
            'food_query' => [
                'en' => 'What would you like to order?',
                'hi' => 'Aap kya order karna chahenge?',
            ],
        ];

        return [
            'type' => 'slot',
            'slot' => $slot,
            'question' => $questions[$slot][$language] ?? $questions[$slot]['en'] ?? 'I need one more detail.',
            'options' => [],
        ];
    }
}

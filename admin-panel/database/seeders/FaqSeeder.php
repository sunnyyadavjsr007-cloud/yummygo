<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $faqs = [
            [
                'question' => 'How do I place an order?',
                'answer' => 'Search for a store or cuisine, add items to your cart, then choose a delivery address and payment method to place your order.',
                'category' => 'Ordering',
                'sort_order' => 1,
            ],
            [
                'question' => 'What payment methods are accepted?',
                'answer' => 'We accept credit/debit cards, UPI, digital wallets, and cash on delivery depending on the store and your location.',
                'category' => 'Payments',
                'sort_order' => 2,
            ],
            [
                'question' => 'Can I track my delivery in real time?',
                'answer' => 'Yes. Once your order is confirmed, open the order tracking screen to see live driver location and status updates.',
                'category' => 'Delivery',
                'sort_order' => 3,
            ],
            [
                'question' => 'My delivery OTP is missing, what should I do?',
                'answer' => 'The OTP is generated automatically a few minutes before the driver arrives. Keep the order tracking screen open, or refresh the order details page.',
                'category' => 'Delivery',
                'sort_order' => 4,
            ],
            [
                'question' => 'How do I cancel or get a refund for an order?',
                'answer' => 'Orders can be cancelled only before the store starts preparing them. Refunds are processed automatically to your original payment method and depend on the order and cancellation policy.',
                'category' => 'Refunds & Cancellations',
                'sort_order' => 5,
            ],
            [
                'question' => 'How do I update my account details?',
                'answer' => 'Go to Profile > Edit Profile to update your name, email, phone number, and saved addresses.',
                'category' => 'Account',
                'sort_order' => 6,
            ],
            [
                'question' => 'How do I become a delivery partner or store partner?',
                'answer' => 'Visit the homepage and choose "Become a Partner", then select Store Partner or Delivery Partner to start your application.',
                'category' => 'Account',
                'sort_order' => 7,
            ],
            [
                'question' => 'How can I contact customer support?',
                'answer' => 'Use the in-app Live Chat under Help & Support, or submit a support ticket with your order number for faster assistance.',
                'category' => 'Ordering',
                'sort_order' => 8,
            ],
        ];

        foreach ($faqs as $faq) {
            Faq::updateOrCreate(
                ['question' => $faq['question']],
                $faq + ['status' => 'active']
            );
        }
    }
}

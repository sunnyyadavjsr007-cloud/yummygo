<?php

namespace App\Services;

class AssistantIntentCatalog
{
    public const INTENTS = [
        'greeting',
        'help',
        'menu_search',
        'store_search',
        'smart_recommendation',
        'add_item',
        'add_more',
        'modify_item',
        'correct_item',
        'confirm_order',
        'undo_action',
        'continue_order',
        'remove_item',
        'quantity_change',
        'coupon',
        'wallet_balance',
        'payment_selection',
        'delivery_address',
        'current_location',
        'order_status',
        'recent_orders',
        'reorder',
        'usual_order',
        'cancel',
        'support_ticket',
        'assistant_usage',
        'out_of_scope',
    ];

    private ?array $examples = null;

    public function examples(): array
    {
        if ($this->examples !== null) {
            return $this->examples;
        }

        $languages = [
            'en' => [
                'please', 'can you', 'i want to', 'help me', 'show me', 'tell me',
                'quickly', 'now', 'for me', 'today',
            ],
            'hi' => [
                'kripya', 'mujhe', 'mere liye', 'jaldi', 'abhi', 'zara',
                'please', 'dikhao', 'batao', 'kar do',
            ],
            'es' => [
                'por favor', 'quiero', 'puedes', 'ayudame a', 'muestrame', 'dime',
                'rapido', 'ahora', 'para mi', 'hoy',
            ],
            'fr' => [
                's il vous plait', 'je veux', 'peux tu', 'aide moi a', 'montre moi', 'dis moi',
                'vite', 'maintenant', 'pour moi', 'aujourd hui',
            ],
            'ur' => [
                'barah e karam', 'mujhe', 'mere liye', 'jaldi', 'abhi', 'zara',
                'dikhao', 'batao', 'kar do', 'chahiye',
            ],
            'ar' => [
                'من فضلك', 'اريد', 'هل يمكنك', 'ساعدني', 'اعرض لي', 'اخبرني',
                'بسرعة', 'الان', 'لي', 'اليوم',
            ],
        ];

        $intentActions = [
            'greeting' => ['say hello', 'start assistant', 'wake up', 'talk to assistant', 'begin chat', 'greet me', 'hello assistant', 'hi assistant'],
            'help' => ['what can you do', 'show help', 'assistant help', 'list options', 'how can you help', 'voice help', 'help me order', 'explain features'],
            'menu_search' => ['search pizza', 'find biryani', 'show burger', 'order dosa', 'get coffee', 'want paneer', 'menu item search', 'food options'],
            'store_search' => ['find restaurants', 'show stores', 'nearby shops', 'open restaurants', 'search store', 'grocery stores', 'best restaurant', 'near me'],
            'smart_recommendation' => ['recommend food', 'suggest dinner', 'what should i eat', 'healthy option', 'cheap meal', 'fastest food', 'group meal', 'comfort food'],
            'add_item' => ['add item', 'put in cart', 'add to order', 'include this', 'add one', 'cart me dalo', 'select this', 'take this'],
            'add_more' => ['add more', 'also add', 'and also', 'one more item', 'include another', 'aur add karo', 'ek aur add', 'add this too'],
            'modify_item' => ['make it large', 'change size', 'make it spicy', 'without onion', 'extra cheese', 'modify item', 'item change karo', 'quantity adjust karo'],
            'correct_item' => ['i meant', 'actually add', 'replace with', 'not this one', 'wrong item', 'mera matlab', 'correct item', 'change to'],
            'confirm_order' => ['confirm order', 'place order', 'checkout now', 'finish order', 'that is all', 'bas ho gaya', 'order confirm karo', 'done checkout'],
            'undo_action' => ['undo that', 'cancel that', 'scratch that', 'go back', 'reverse last', 'last action undo', 'pichla hatao', 'galti se'],
            'continue_order' => ['continue order', 'resume order', 'keep going', 'continue checkout', 'draft dikhao', 'order continue karo', 'cart dikhao', 'resume draft'],
            'remove_item' => ['remove item', 'delete item', 'take out item', 'remove from cart', 'cancel item', 'cart se hatao', 'drop this', 'remove last'],
            'quantity_change' => ['increase quantity', 'decrease quantity', 'one more', 'make it two', 'add another', 'less quantity', 'more quantity', 'change quantity'],
            'coupon' => ['apply coupon', 'best discount', 'promo code', 'discount laga', 'offer lagao', 'use coupon', 'save money', 'available coupon'],
            'wallet_balance' => ['wallet balance', 'money in wallet', 'wallet amount', 'check wallet', 'balance kitna', 'wallet me kitna', 'my balance', 'show wallet'],
            'payment_selection' => ['pay by wallet', 'cash on delivery', 'use upi', 'pay online', 'select payment', 'payment method', 'card payment', 'cash payment'],
            'delivery_address' => ['select address', 'change address', 'deliver to home', 'deliver to office', 'saved address', 'delivery address', 'address choose', 'where deliver'],
            'current_location' => ['use current location', 'use my location', 'detect location', 'phone location', 'gps location', 'current gps', 'location permission', 'near my location'],
            'order_status' => ['track order', 'where is my order', 'order status', 'delivery status', 'mera order kaha', 'latest order status', 'track delivery', 'current order'],
            'recent_orders' => ['recent orders', 'my orders', 'order history', 'last orders', 'show orders', 'previous orders', 'past orders', 'orders list'],
            'reorder' => ['reorder', 'repeat order', 'order again', 'repeat last order', 'same order', 'pichla order bhejo', 'last order again', 'buy again'],
            'usual_order' => ['usual order', 'my usual', 'regular order', 'favorite order', 'same as usual', 'daily order', 'mera usual', 'routine order'],
            'cancel' => ['cancel', 'stop', 'abort', 'never mind', 'ruk jao', 'mat karo', 'cancel draft', 'stop order'],
            'support_ticket' => ['contact support', 'raise complaint', 'create ticket', 'help from support', 'order problem', 'support ticket', 'complain', 'customer care'],
            'assistant_usage' => ['ai minutes', 'free minutes', 'gemini usage', 'assistant usage', 'minutes left', 'usage balance', 'ai time left', 'free ai time'],
            'out_of_scope' => ['weather', 'news', 'cricket score', 'write code', 'movie review', 'politics', 'history question', 'solve math'],
        ];

        $examples = [];
        foreach ($languages as $language => $prefixes) {
            foreach ($intentActions as $intent => $actions) {
                foreach ($prefixes as $prefix) {
                    foreach ($actions as $action) {
                        $text = trim("{$prefix} {$action}");
                        $examples[$language . '|' . $intent . '|' . md5($text)] = [
                            'language' => $language,
                            'intent' => $intent,
                            'text' => $text,
                        ];
                    }
                }
            }
        }

        $seed = [
            ['en', 'wallet_balance', 'how much money is in my wallet'],
            ['hi', 'wallet_balance', 'mere wallet me kitna balance hai'],
            ['es', 'wallet_balance', 'cuanto saldo tengo en mi billetera'],
            ['fr', 'wallet_balance', 'combien ai je dans mon portefeuille'],
            ['ur', 'wallet_balance', 'mere wallet mein kitna balance hai'],
            ['ar', 'wallet_balance', 'كم رصيدي في المحفظة'],
            ['en', 'order_status', 'where is my order'],
            ['hi', 'order_status', 'mera order kaha hai'],
            ['es', 'order_status', 'donde esta mi pedido'],
            ['fr', 'order_status', 'ou est ma commande'],
            ['ur', 'order_status', 'mera order kahan hai'],
            ['ar', 'order_status', 'اين طلبي'],
            ['en', 'store_search', 'show me open restaurants nearby'],
            ['hi', 'store_search', 'nearby store dikhao'],
            ['es', 'store_search', 'muestrame restaurantes abiertos cerca'],
            ['fr', 'store_search', 'montre moi les restaurants ouverts pres de moi'],
            ['ur', 'store_search', 'qareeb ke store dikhao'],
            ['ar', 'store_search', 'اعرض المطاعم المفتوحة القريبة'],
        ];

        foreach ($seed as [$language, $intent, $text]) {
            $examples[$language . '|' . $intent . '|' . md5($text)] = compact('language', 'intent', 'text');
        }

        return $this->examples = array_values($examples);
    }

    public function count(): int
    {
        return count($this->examples());
    }

    public function intents(): array
    {
        return self::INTENTS;
    }
}

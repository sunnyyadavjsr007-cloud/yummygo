<?php

namespace App\Services;

use Illuminate\Support\Str;

class AssistantIntentRouter
{
    public function __construct(private readonly AssistantIntentCatalog $catalog)
    {
    }

    public function classify(string $message, ?string $language = null): array
    {
        $normalized = $this->normalize($message);
        if ($normalized === '') {
            return $this->result('help', 0.52, $language ?: 'en');
        }

        $menuQuery = $this->extractMenuQuery($message);
        $scores = [];
        foreach ($this->signals() as $intent => $signals) {
            foreach ($signals as $signal) {
                $needle = $this->normalize($signal);
                if ($needle !== '' && $this->signalMatches($normalized, $needle)) {
                    $scores[$intent] = max($scores[$intent] ?? 0, $this->signalConfidence($intent, $needle, $normalized));
                }
            }
        }

        if ($this->looksLikeOrderStatusRequest($normalized)) {
            $scores['order_status'] = max($scores['order_status'] ?? 0, 0.93);
        }

        if ($this->looksLikeSupportRequest($normalized)) {
            $scores['support_ticket'] = max($scores['support_ticket'] ?? 0, 0.93);
        }

        foreach ($this->zeroTouchIntentScores($normalized) as $intent => $score) {
            $scores[$intent] = max($scores[$intent] ?? 0, $score);
        }

        foreach ($this->catalog->examples() as $example) {
            $text = $this->normalize((string) $example['text']);
            if ($text !== '' && ($normalized === $text || str_contains($normalized, $text) || str_contains($text, $normalized))) {
                $intent = (string) $example['intent'];
                $scores[$intent] = max($scores[$intent] ?? 0, $normalized === $text ? 0.96 : 0.74);
            }
        }

        if ($this->looksLikeFoodRequest($normalized, $menuQuery)) {
            $scores['menu_search'] = max($scores['menu_search'] ?? 0, $this->containsFoodName($normalized) ? 0.90 : 0.74);
        }

        if ($scores === []) {
            return $this->result('unknown', 0.35, $language ?: 'en');
        }

        arsort($scores);
        $intent = (string) array_key_first($scores);

        return $this->result($intent, (float) $scores[$intent], $language ?: 'en');
    }

    public function extractStoreQuery(string $message): string
    {
        $query = $this->normalize($message);
        $remove = [
            'show', 'me', 'my', 'find', 'search', 'nearby', 'open', 'restaurants', 'restaurant', 'stores', 'store',
            'dikhao', 'batao', 'muestrame', 'restaurantes', 'tiendas', 'montre', 'restaurants ouverts',
            'اعرض', 'مطاعم', 'متاجر', 'قريبة', 'qareeb', 'ke',
        ];

        foreach ($remove as $token) {
            $query = trim(preg_replace('/\b' . preg_quote($this->normalize($token), '/') . '\b/u', ' ', $query) ?? $query);
        }

        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);

        return mb_strlen($query) < 3 ? '' : $query;
    }

    public function extractMenuQuery(string $message): string
    {
        $normalized = $this->normalize($message);
        if ($normalized === '') {
            return '';
        }

        if ($this->isProtectedNonMenuRequest($normalized)) {
            return '';
        }

        $query = $normalized;
        foreach ($this->menuStopWords() as $token) {
            $query = trim(preg_replace('/\b' . preg_quote($this->normalize($token), '/') . '\b/u', ' ', $query) ?? $query);
        }

        $query = preg_replace('/\b\d+\b/u', ' ', $query) ?? $query;
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        if ($query === '' || $this->isGenericMenuQuery($query)) {
            return '';
        }

        $parts = preg_split('/\s+/u', $query) ?: [];
        if (count($parts) > 8) {
            $query = implode(' ', array_slice($parts, 0, 8));
        }

        return mb_strlen($query) < 2 ? '' : mb_substr($query, 0, 80);
    }

    private function result(string $intent, float $confidence, string $language): array
    {
        return [
            'intent' => $intent,
            'confidence' => round(max(0.0, min(0.99, $confidence)), 2),
            'language' => $language,
        ];
    }

    private function signalConfidence(string $intent, string $signal, string $message): float
    {
        $base = match ($intent) {
            'wallet_balance', 'order_status', 'recent_orders', 'reorder', 'usual_order',
            'coupon', 'payment_selection', 'support_ticket', 'assistant_usage' => 0.93,
            'confirm_order', 'undo_action', 'correct_item', 'continue_order' => 0.90,
            'add_more', 'modify_item' => 0.84,
            'store_search', 'current_location', 'delivery_address' => 0.88,
            'greeting', 'help', 'out_of_scope', 'cancel' => 0.90,
            'smart_recommendation' => 0.82,
            default => 0.76,
        };

        if ($message === $signal) {
            $base += 0.05;
        }

        return $base;
    }

    private function looksLikeFoodRequest(string $message, string $menuQuery): bool
    {
        if ($menuQuery === '' || $this->isProtectedNonMenuRequest($message)) {
            return $this->containsFoodName($message);
        }

        foreach (['want', 'need', 'get', 'buy', 'show', 'search', 'find', 'mangao', 'mangwa', 'bhej', 'dikhao'] as $verb) {
            if (str_contains($message, $verb)) {
                return true;
            }
        }

        foreach ([
            'pizza', 'biryani', 'burger', 'dosa', 'idli', 'coffee', 'tea', 'paneer', 'chicken',
            'momos', 'pasta', 'sandwich', 'coke', 'cola', 'thali', 'shawarma', 'roll',
            'atta', 'rice', 'dal', 'milk', 'bread', 'oil', 'ghee', 'sugar', 'salt', 'flour',
            'atta', 'rice', 'dal', 'milk', 'bread', 'oil', 'ghee', 'sugar', 'salt', 'flour',
        ] as $food) {
            if (str_contains($message, $food)) {
                return true;
            }
        }

        foreach (['order', 'chahiye', 'quiero', 'commande', 'اريد', 'طلب', 'add'] as $verb) {
            if (str_contains($message, $verb)) {
                return true;
            }
        }

        return false;
    }

    private function containsFoodName(string $message): bool
    {
        foreach ([
            'pizza', 'biryani', 'burger', 'dosa', 'idli', 'coffee', 'tea', 'paneer', 'chicken',
            'momos', 'pasta', 'sandwich', 'coke', 'cola', 'thali', 'shawarma', 'roll',
        ] as $food) {
            if (str_contains($message, $food)) {
                return true;
            }
        }

        return false;
    }

    private function zeroTouchIntentScores(string $message): array
    {
        $scores = [];
        foreach ([
            'add_more' => ['add more', 'also add', 'and also', 'add this too', 'aur add', 'ek aur add', 'include another'],
            'modify_item' => ['make it large', 'make it small', 'make it medium', 'change size', 'extra cheese', 'without onion', 'less spicy', 'more spicy', 'modify item', 'item change karo'],
            'correct_item' => ['i meant', 'actually', 'not this one', 'wrong item', 'replace with', 'change to', 'mera matlab', 'galat item'],
            'confirm_order' => ['confirm order', 'place order', 'checkout now', 'finish order', 'that is all', 'thats it', "that's it", 'done', 'bas ho gaya', 'order confirm karo'],
            'undo_action' => ['undo that', 'cancel that', 'scratch that', 'go back', 'reverse last', 'undo last', 'pichla hatao', 'galti se'],
            'continue_order' => ['continue order', 'resume order', 'keep going', 'continue checkout', 'show draft', 'show cart', 'cart dikhao', 'order continue karo'],
        ] as $intent => $signals) {
            foreach ($signals as $signal) {
                if (str_contains($message, $this->normalize($signal))) {
                    $scores[$intent] = max($scores[$intent] ?? 0, in_array($intent, ['add_more', 'modify_item'], true) ? 0.84 : 0.90);
                }
            }
        }

        return $scores;
    }

    private function signalMatches(string $message, string $signal): bool
    {
        if (! preg_match('/[^\x00-\x7F]/', $signal) && ! str_contains($signal, ' ')) {
            return preg_match('/(^|\s)' . preg_quote($signal, '/') . '($|\s)/u', $message) === 1;
        }

        return str_contains($message, $signal);
    }

    private function normalize(string $value): string
    {
        $value = Str::lower(trim($value));
        $value = strtr($value, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function knownFoodTerms(): array
    {
        return [
            'paneer burger', 'chicken burger', 'veg burger', 'pizza', 'biryani', 'burger',
            'dosa', 'idli', 'coffee', 'tea', 'paneer', 'chicken', 'momos', 'pasta',
            'sandwich', 'coke', 'cola', 'thali', 'shawarma', 'roll', 'atta', 'rice',
            'dal', 'milk', 'bread', 'oil', 'ghee', 'sugar', 'salt', 'flour',
        ];
    }

    private function menuStopWords(): array
    {
        return [
            'please', 'pls', 'can', 'you', 'could', 'would', 'i', 'me', 'my', 'am',
            'and', 'also', 'too', 'actually', 'meant', 'mean', 'a', 'an', 'the', 'want',
            'need', 'like', 'to', 'for', 'now', 'today', 'quickly', 'show', 'search',
            'find', 'get', 'give', 'buy', 'order', 'add', 'put', 'in', 'cart', 'menu',
            'item', 'items', 'product', 'products', 'food', 'dish', 'dishes', 'near',
            'nearby', 'available', 'do', 'hai', 'hain', 'mujhe', 'mere', 'liye',
            'chahiye', 'dikhao', 'batao', 'kar', 'karo', 'bhej', 'mangao', 'mangwa',
            'zara', 'jaldi', 'bhi', 'takeaway', 'pickup', 'delivery', 'suggest', 'rs', 'inr',
            'under', 'ke', 'andar', 'por', 'favor', 'quiero', 'puedes', 'buscar',
            'mostrar', 'muestrame', 'je', 'veux', 'montre', 'cherche',
        ];
    }

    private function isProtectedNonMenuRequest(string $message): bool
    {
        foreach ([
            'wallet', 'balance', 'order status', 'track order', 'track my order',
            'where is my order', 'where can i see my order', 'current order',
            'recent order', 'recent orders', 'order history', 'my orders',
            'support', 'complaint', 'complain', 'ticket', 'customer care',
            'refund', 'return', 'payment', 'pay by', 'cash on delivery',
            'coupon', 'promo', 'discount', 'address', 'location', 'gps',
            'cancel order', 'cancel my order', 'restaurant', 'restaurants',
            'store', 'stores', 'shop', 'shops',
        ] as $token) {
            if (str_contains($message, $token)) {
                return true;
            }
        }

        return false;
    }

    private function isGenericMenuQuery(string $query): bool
    {
        return in_array($query, [
            'food', 'menu', 'item', 'items', 'product', 'products', 'dish',
            'dishes', 'anything', 'something', 'kuch', 'khana', 'meal',
        ], true);
    }

    private function looksLikeOrderStatusRequest(string $message): bool
    {
        return (str_contains($message, 'order') || str_contains($message, 'delivery'))
            && (str_contains($message, 'where') || str_contains($message, 'track') || str_contains($message, 'status') || str_contains($message, 'kaha') || str_contains($message, 'kahan') || str_contains($message, 'see'));
    }

    private function looksLikeSupportRequest(string $message): bool
    {
        return str_contains($message, 'support')
            || str_contains($message, 'complaint')
            || str_contains($message, 'complain')
            || str_contains($message, 'customer care')
            || str_contains($message, 'refund')
            || str_contains($message, 'return issue')
            || str_contains($message, 'order problem');
    }

    private function signals(): array
    {
        return [
            'greeting' => ['hello', 'hi', 'hey', 'namaste', 'salam', 'hola', 'bonjour', 'مرحبا', 'السلام عليكم'],
            'help' => ['what can you do', 'help', 'assistant help', 'kya kar sakte', 'que puedes hacer', 'ayuda', 'aide', 'مساعدة', 'madad'],
            'wallet_balance' => ['wallet balance', 'wallet me kitna', 'wallet mein kitna', 'wallet میں', 'کتنا balance', 'balance kitna', 'my balance', 'saldo', 'billetera', 'portefeuille', 'رصيدي', 'المحفظة'],
            'assistant_usage' => ['ai minute', 'free minute', 'gemini minute', 'assistant usage', 'minutes left', 'ai time', 'free ai'],
            'order_status' => ['where is my order', 'track order', 'order status', 'mera order kaha', 'mera order kahan', 'delivery kaha', 'donde esta mi pedido', 'estado de mi pedido', 'ou est ma commande', 'suivre ma commande', 'اين طلبي', 'حالة طلبي'],
            'recent_orders' => ['recent orders', 'my orders', 'order history', 'latest order', 'pichla order', 'mere orders', 'mis pedidos', 'pedidos recientes', 'mes commandes', 'commandes recentes', 'طلباتي', 'الطلبات السابقة'],
            'reorder' => ['reorder', 'repeat order', 'repeat last order', 'same order', 'last order again', 'pichla order bhejo', 'volver a pedir', 'repetir pedido', 'recommander', 'repete ma commande', 'اعد الطلب', 'كرر الطلب'],
            'usual_order' => ['usual order', 'my usual', 'regular order', 'same as usual', 'mera usual', 'pedido habitual', 'commande habituelle', 'طلبي المعتاد'],
            'coupon' => ['coupon', 'promo', 'discount', 'offer', 'best coupon', 'coupon laga', 'descuento', 'cupon', 'reduction', 'promo code', 'قسيمة', 'خصم'],
            'payment_selection' => ['wallet se pay', 'pay by wallet', 'cash on delivery', 'cod', 'upi', 'card payment', 'payment method', 'pagar', 'pago', 'paiement', 'دفع', 'الدفع'],
            'delivery_address' => ['delivery address', 'select address', 'change address', 'deliver to', 'saved address', 'address choose', 'direccion', 'adresse', 'عنوان التوصيل'],
            'current_location' => ['current location', 'use my location', 'detect location', 'gps', 'phone location', 'ubicacion actual', 'ma position', 'موقعي الحالي'],
            'store_search' => ['restaurant near', 'restaurants nearby', 'open restaurants', 'show stores', 'nearby store', 'store dikhao', 'restaurants abiertos', 'restaurantes cerca', 'restaurants ouverts', 'اعرض المطاعم', 'مطاعم قريبة'],
            'smart_recommendation' => ['recommend', 'suggest', 'what should i eat', 'healthy option', 'cheap meal', 'fastest food', 'sugiere', 'recomienda', 'recommande', 'اقتراح', 'رشح'],
            'add_item' => ['add item', 'add this', 'put in cart', 'cart me dalo', 'include this', 'agrega', 'ajoute', 'اضف'],
            'remove_item' => ['remove item', 'remove last', 'delete item', 'cart se hatao', 'quitar', 'elimina', 'retire', 'supprime', 'احذف'],
            'quantity_change' => ['one more', 'ek aur', 'add another', 'make it two', 'increase quantity', 'decrease quantity', 'otro mas', 'encore un', 'واحد آخر'],
            'support_ticket' => ['support', 'complaint', 'complain', 'customer care', 'raise ticket', 'order problem', 'soporte', 'queja', 'support client', 'reclamation', 'دعم', 'شكوى'],
            'cancel' => ['cancel', 'stop', 'abort', 'never mind', 'ruk', 'mat karo', 'cancelar', 'parar', 'annuler', 'arrete', 'الغاء', 'توقف'],
            'out_of_scope' => ['weather', 'news', 'cricket', 'football', 'politics', 'write code', 'movie', 'joke', 'mausam', 'noticias', 'meteo', 'طقس', 'اخبار'],
        ];
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Str;

class AssistantLanguageService
{
    public function detect(string $message, ?string $fallback = null): string
    {
        $normalized = Str::lower($message);
        foreach ([
            'en-US' => ['american english', 'us english'],
            'en-CA' => ['canadian english', 'canada english'],
            'en-NG' => ['nigerian english', 'nigeria english'],
            'es' => ['español', 'espanol', 'spanish', 'castellano', 'hola', 'quiero', 'pedido', 'billetera', 'cupon'],
            'fr' => ['français', 'francais', 'french', 'bonjour', 'commande', 'portefeuille', 'je veux', 'coupon'],
            'ur' => ['urdu', 'mujhay', 'qareeb', 'barah e karam'],
            'ar-SA' => ['saudi arabic', 'saudi language', 'arabic', 'arabi'],
            'bho' => ['bhojpuri', 'humke', 'hamra', 'ka ho', 'baa', 'raua'],
        ] as $locale => $tokens) {
            foreach ($tokens as $token) {
                if (str_contains($normalized, Str::lower($token))) {
                    return $locale;
                }
            }
        }

        if (preg_match('/[\x{0980}-\x{09FF}]/u', $message)) return 'bn';
        if (preg_match('/[\x{0B80}-\x{0BFF}]/u', $message)) return 'ta';
        if (preg_match('/[\x{0C00}-\x{0C7F}]/u', $message)) return 'te';
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $message)) {
            foreach (['ہے', 'آپ', 'کیا', 'چاہیے', 'میرا', 'مجھے', 'ÛÛ’', 'Ø¢Ù¾', 'Ú©ÛŒØ§', 'Ú†Ø§ÛÛŒÛ’', 'Ù…ÛŒØ±Ø§', 'Ù…Ø¬Ú¾Û’'] as $urduToken) {
                if (str_contains($message, $urduToken)) return 'ur';
            }
            return 'ar-SA';
        }
        if (preg_match('/\p{Devanagari}/u', $message)) return 'hi';

        if ($this->isRomanHindi($normalized)) {
            return 'hi';
        }

        return $fallback ?: 'en';
    }

    private function isRomanHindi(string $message): bool
    {
        $hindiTokens = [
            'chahiye', 'bhej', 'bhejo', 'karo', 'kar do', 'laga', 'lagao', 'haan',
            'nahi', 'nahin', 'jaldi', 'sasta', 'mere', 'mera', 'meri', 'mujhe',
            'kaise', 'kitna', 'kahan', 'kaha', 'dikhao', 'batao', 'ek aur', 'ruk',
            'mat karo', 'bas', 'ho gaya',
        ];
        $englishTokens = [
            'please', 'want', 'need', 'order', 'show', 'find', 'search', 'wallet',
            'balance', 'payment', 'support', 'coupon', 'restaurant', 'store',
            'delivery', 'address', 'track', 'history', 'usual',
        ];

        $hindiHits = 0;
        foreach ($hindiTokens as $token) {
            if (preg_match('/(^|\s)' . preg_quote($token, '/') . '($|\s)/u', $message)) {
                $hindiHits++;
            }
        }

        if ($hindiHits === 0) {
            return false;
        }

        $englishHits = 0;
        foreach ($englishTokens as $token) {
            if (preg_match('/(^|\s)' . preg_quote($token, '/') . '($|\s)/u', $message)) {
                $englishHits++;
            }
        }

        return $hindiHits >= 2 || ($hindiHits === 1 && $englishHits === 0);
    }

    public function line(string $language, string $english, ?string $hinglish = null): string
    {
        return in_array($language, ['hi', 'hi-IN', 'hinglish', 'bho'], true)
            ? ($hinglish ?: $english)
            : $english;
    }

    public function phrase(string $language, string $key, array $replace = []): string
    {
        $family = [
            'hi-IN' => 'hi',
            'hinglish' => 'hi',
            'bho' => 'hi',
            'ar-SA' => 'ar',
        ][$language] ?? $language;

        $lines = [
            'assistant_help' => [
                'en' => 'I can help with food, stores, orders, wallet, coupons, payments, delivery address, and support.',
                'hi' => 'Main food, stores, orders, wallet, coupons, payment, delivery address aur support mein madad kar sakta hu.',
                'es' => 'Puedo ayudar con comida, tiendas, pedidos, billetera, cupones, pagos, direccion de entrega y soporte.',
                'fr' => 'Je peux aider avec les repas, magasins, commandes, portefeuille, coupons, paiements, adresse de livraison et support.',
                'ur' => 'Main food, stores, orders, wallet, coupons, payment, delivery address aur support mein madad kar sakta hun.',
                'ar' => 'يمكنني المساعدة في الطعام والمتاجر والطلبات والمحفظة والكوبونات والدفع وعنوان التوصيل والدعم.',
            ],
            'low_confidence' => [
                'en' => 'I can help with food, stores, orders, wallet, coupons, or support. What would you like to do?',
                'hi' => 'Main food, stores, orders, wallet, coupons ya support mein madad kar sakta hu. Aap kya karna chahenge?',
                'es' => 'Puedo ayudar con comida, tiendas, pedidos, billetera, cupones o soporte. Que quieres hacer?',
                'fr' => 'Je peux aider avec les repas, magasins, commandes, portefeuille, coupons ou support. Que voulez-vous faire?',
                'ur' => 'Main food, stores, orders, wallet, coupons ya support mein madad kar sakta hun. Aap kya karna chahenge?',
                'ar' => 'يمكنني المساعدة في الطعام أو المتاجر أو الطلبات أو المحفظة أو الكوبونات أو الدعم. ماذا تريد أن تفعل؟',
            ],
            'support_prompt' => [
                'en' => 'Tell me the issue in one sentence, and I can create a support ticket for you.',
                'hi' => 'Issue ek sentence mein bata dijiye, main aapke liye support ticket bana sakta hu.',
                'es' => 'Dime el problema en una frase y puedo crear un ticket de soporte.',
                'fr' => 'Dites-moi le probleme en une phrase et je peux creer un ticket support.',
                'ur' => 'Issue ek sentence mein bata dijiye, main aap ke liye support ticket bana sakta hun.',
                'ar' => 'اخبرني بالمشكلة في جملة واحدة ويمكنني إنشاء تذكرة دعم لك.',
            ],
            'payment_prompt' => [
                'en' => 'I can choose payment after an order draft is ready. You can say wallet, cash, UPI, or card during checkout.',
                'hi' => 'Order draft ready hone ke baad payment choose kar sakte hain. Checkout par wallet, cash, UPI ya card bol sakte hain.',
                'es' => 'Puedo elegir el pago cuando el borrador del pedido este listo. Puedes decir billetera, efectivo, UPI o tarjeta.',
                'fr' => 'Je peux choisir le paiement quand le brouillon de commande est pret. Vous pouvez dire portefeuille, especes, UPI ou carte.',
                'ur' => 'Order draft ready hone ke baad payment choose kar sakte hain. Checkout par wallet, cash, UPI ya card bol sakte hain.',
                'ar' => 'يمكنني اختيار الدفع بعد تجهيز مسودة الطلب. يمكنك قول محفظة أو نقدا أو UPI أو بطاقة عند الدفع.',
            ],
            'address_prompt' => [
                'en' => 'I can use a delivery address once we start an order. What would you like to order first?',
                'hi' => 'Order start hone ke baad main delivery address use kar sakta hu. Pehle aap kya order karna chahenge?',
                'es' => 'Puedo usar una direccion de entrega cuando empecemos un pedido. Que quieres pedir primero?',
                'fr' => 'Je peux utiliser une adresse de livraison quand nous commencons une commande. Que voulez-vous commander d abord?',
                'ur' => 'Order start hone ke baad main delivery address use kar sakta hun. Pehle aap kya order karna chahenge?',
                'ar' => 'يمكنني استخدام عنوان التوصيل بعد بدء الطلب. ماذا تريد أن تطلب أولا؟',
            ],
            'location_prompt' => [
                'en' => 'I can use current location after permission. Start an order or store search, then I will ask for location if needed.',
                'hi' => 'Permission ke baad main current location use kar sakta hu. Order ya store search start kijiye, zarurat par location puchunga.',
                'es' => 'Puedo usar la ubicacion actual con permiso. Empieza un pedido o busqueda de tienda y pedire ubicacion si hace falta.',
                'fr' => 'Je peux utiliser la position actuelle avec autorisation. Lancez une commande ou recherche de magasin, puis je demanderai la position si besoin.',
                'ur' => 'Permission ke baad main current location use kar sakta hun. Order ya store search start kijiye, zarurat par location puchunga.',
                'ar' => 'يمكنني استخدام موقعك الحالي بعد الإذن. ابدأ طلبا أو بحثا عن متجر وسأطلب الموقع عند الحاجة.',
            ],
        ];

        $line = $lines[$key][$family] ?? $lines[$key]['en'] ?? $key;
        foreach ($replace as $name => $value) {
            $line = str_replace('{' . $name . '}', (string) $value, $line);
        }

        return $line;
    }
}

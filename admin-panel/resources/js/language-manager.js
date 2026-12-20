/**
 * Language and Translation Management JavaScript
 * Handles language switching, RTL/LTR adjustments, and dynamic translations
 */

class LanguageManager {
    constructor() {
        this.currentLanguage = this.getCurrentLanguage();
        this.supportedLanguages = window.supportedLanguages || {};
        this.translations = {};
        this.init();
    }

    /**
     * Initialize the language manager
     */
    init() {
        this.loadTranslations();
        this.setupLanguageObserver();
        this.applyRTLSupport();
    }

    /**
     * Get current language from storage
     */
    getCurrentLanguage() {
        return document.documentElement.lang || 
               localStorage.getItem('app_language') || 
               document.querySelector('meta[name="language"]')?.content || 
               'en';
    }

    /**
     * Load translations for current language
     */
    loadTranslations() {
        const language = this.currentLanguage;
        
        fetch(`/api/translations/${language}`)
            .then(response => response.json())
            .then(data => {
                this.translations = data.translations;
                document.documentElement.lang = language;
                document.documentElement.dir = data.rtl ? 'rtl' : 'ltr';
            })
            .catch(error => console.error('Error loading translations:', error));
    }

    /**
     * Translate a key
     */
    trans(key, params = {}) {
        let value = key;
        const keys = key.split('.');
        let obj = this.translations;

        for (let k of keys) {
            if (obj && obj[k]) {
                obj = obj[k];
            } else {
                return key;
            }
        }

        value = obj;

        // Replace parameters
        for (let [param, replacement] of Object.entries(params)) {
            value = value.replace(`{${param}}`, replacement);
            value = value.replace(`{{${param}}}`, replacement);
        }

        return value;
    }

    /**
     * Switch language
     */
    switchLanguage(language) {
        if (!this.supportedLanguages[language]) {
            console.error(`Language ${language} is not supported`);
            return;
        }

        localStorage.setItem('app_language', language);
        window.location.href = `/language/${language}`;
    }

    /**
     * Setup MutationObserver to detect language changes
     */
    setupLanguageObserver() {
        const observer = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                if (mutation.type === 'attributes' && mutation.attributeName === 'dir') {
                    this.updateRTLClasses();
                }
            });
        });

        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['dir'],
        });
    }

    /**
     * Apply RTL support
     */
    applyRTLSupport() {
        const isRTL = this.isRTL();
        const htmlElement = document.documentElement;

        if (isRTL) {
            htmlElement.setAttribute('dir', 'rtl');
            document.body.style.direction = 'rtl';
            document.body.style.textAlign = 'right';
        } else {
            htmlElement.setAttribute('dir', 'ltr');
            document.body.style.direction = 'ltr';
            document.body.style.textAlign = 'left';
        }

        this.updateRTLClasses();
    }

    /**
     * Update RTL classes
     */
    updateRTLClasses() {
        const htmlElement = document.documentElement;
        const isRTL = htmlElement.getAttribute('dir') === 'rtl';

        if (isRTL) {
            htmlElement.classList.add('rtl');
            htmlElement.classList.remove('ltr');
        } else {
            htmlElement.classList.add('ltr');
            htmlElement.classList.remove('rtl');
        }
    }

    /**
     * Check if current language is RTL
     */
    isRTL() {
        const rtlLanguages = ['ar', 'ur'];
        return rtlLanguages.includes(this.currentLanguage);
    }

    /**
     * Get all supported languages
     */
    getSupportedLanguages() {
        return this.supportedLanguages;
    }

    /**
     * Get language info
     */
    getLanguageInfo(language) {
        return this.supportedLanguages[language];
    }

    /**
     * Update page translations dynamically
     */
    updatePageTranslations() {
        const elements = document.querySelectorAll('[data-trans]');
        
        elements.forEach(element => {
            const key = element.getAttribute('data-trans');
            const params = element.getAttribute('data-trans-params') ? 
                JSON.parse(element.getAttribute('data-trans-params')) : {};
            
            element.textContent = this.trans(key, params);
        });
    }
}

// Initialize language manager when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    window.languageManager = new LanguageManager();
});

// Global translation function
function trans(key, params = {}) {
    return window.languageManager ? window.languageManager.trans(key, params) : key;
}

// Global language switch function
function switchLanguage(language) {
    if (window.languageManager) {
        window.languageManager.switchLanguage(language);
    }
}

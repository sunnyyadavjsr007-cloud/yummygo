@php
    $appName = App\Models\AppSetting::getValue('app_name', config('app.name', 'App'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQs | {{ $appName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
@include('partials.public-blade-polish')
</head>
<body class="bg-light">
    <main class="container py-5">
        <a href="{{ route('home') }}" class="text-decoration-none mb-4 d-inline-block">&larr; Back to home</a>
        <div class="bg-white shadow-sm rounded-4 p-5">
            <h1 class="display-6 fw-bold">Frequently Asked Questions</h1>
            <p class="lead text-muted">Answers to common questions about ordering, shipping, payments and support.</p>

            <div class="accordion mt-4" id="faqAccordion">
                @forelse($faqs as $faq)
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="faqHeading{{ $faq->id }}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq{{ $faq->id }}" aria-expanded="false" aria-controls="faq{{ $faq->id }}">
                                {{ $faq->question }}
                            </button>
                        </h2>
                        <div id="faq{{ $faq->id }}" class="accordion-collapse collapse" aria-labelledby="faqHeading{{ $faq->id }}" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">{{ $faq->answer }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted">No FAQs have been published yet.</p>
                @endforelse
            </div>

            <div class="mt-5">
                <a href="{{ route('support.create') }}" class="btn btn-primary">Need more help?</a>
            </div>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
@include('partials.web-visit-tracker', ['panel' => 'frontend'])
</body>
</html>

    <style>
        .fc-site-footer a { color: #fff; text-decoration: none; }
        .fc-site-footer a:hover { text-decoration: underline; }
        .fc-site-footer a:focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; }
    </style>
    <footer class="fc-site-footer mt-auto py-4">
        <div class="container">
            <div class="row g-3 align-items-center">
                <div class="col-md-7">
                    <p class="mb-0 small">&copy; {{ date('Y') }} Lal Bahadur Shastri National Academy of Administration, Mussoorie, Uttarakhand</p>
                </div>
                <div class="col-md-5">
                    <nav aria-label="Footer">
                        <ul class="list-unstyled d-flex flex-wrap justify-content-md-end gap-3 mb-0 small">
                            <li><a href="{{ route('fc.faqs.all') }}">Need Help (FAQs)</a></li>
                            <li>
                                <a href="https://www.lbsnaa.gov.in/footer_menu/contact-us" target="_blank" rel="noopener">Contact Us<span class="visually-hidden"> (opens in a new tab)</span></a>
                            </li>
                            {{-- shortcut: no privacy-policy URL is known yet; replace # once LBSNAA confirms it. --}}
                            <li><a href="#">Privacy Policy</a></li>
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-j1CDi7MgGQ12Z7Qab0qlWQ/Qqz24Gc6BM0thvEMVjHnfYGF0rmFCozFSxQBxwHKO" crossorigin="anonymous">
    </script>
    <script>
        // GIGW text-size control (header A- / A / A+). Scales rem-based type via the root font size.
        (function () {
            var sizes = { dec: '87.5%', reset: '', inc: '112.5%' };
            var root = document.documentElement;
            function apply(key) {
                root.style.fontSize = sizes[key];
                document.querySelectorAll('[data-fc-textsize]').forEach(function (b) {
                    b.setAttribute('aria-pressed', String(b.getAttribute('data-fc-textsize') === key));
                });
            }
            var saved = null;
            try { saved = localStorage.getItem('fcTextSize'); } catch (e) {}
            apply(Object.prototype.hasOwnProperty.call(sizes, saved) ? saved : 'reset');
            document.addEventListener('click', function (e) {
                var b = e.target.closest('[data-fc-textsize]');
                if (!b) return;
                var key = b.getAttribute('data-fc-textsize');
                apply(key);
                try { localStorage.setItem('fcTextSize', key); } catch (e) {}
            });
        })();
    </script>

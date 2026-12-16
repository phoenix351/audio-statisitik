{{-- Asisten Percakapan Statistik BPS (Teks & Suara Kore On-Demand) --}}
<div id="stat-assistant-root" class="z-50">
    {{-- Tombol Buka Asisten --}}
    <button id="stat-assistant-fab" type="button"
        class="fixed bottom-20 right-6 bg-indigo-600 hover:bg-indigo-700 focus:ring-4 focus:ring-indigo-300 text-white px-4 py-3 rounded-full shadow-lg flex items-center gap-2 transition-transform hover:scale-105 z-40"
        aria-label="Buka Asisten Statistik BPS untuk tanya jawab teks atau suara (Pintasan Alt + A)"
        aria-expanded="false" aria-controls="stat-assistant-drawer">
        <i class="fas fa-comments" aria-hidden="true"></i>
        <span class="font-medium text-sm">Tanya Statistik</span>
    </button>

    {{-- Drawer Percakapan --}}
    <div id="stat-assistant-drawer"
        class="fixed inset-y-0 right-0 w-full sm:w-[28rem] bg-white shadow-2xl border-l border-gray-200 transform translate-x-full transition-transform duration-300 flex flex-col z-50 hidden"
        role="dialog" aria-modal="true" aria-labelledby="stat-assistant-title">

        {{-- Header --}}
        <div class="px-4 py-3 bg-indigo-700 text-white flex items-center justify-between gap-2">
            <div class="min-w-0">
                <h2 id="stat-assistant-title" class="text-base font-semibold truncate">
                    Asisten Statistik BPS
                </h2>
                <p id="stat-assistant-context" class="text-xs text-indigo-100 truncate hidden"></p>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <a href="{{ route('guide') }}"
                    class="text-xs bg-indigo-800 hover:bg-indigo-600 px-2 py-1.5 rounded focus:outline-none focus:ring-2 focus:ring-white"
                    aria-label="Buka panduan pengguna aksesibilitas">
                    Panduan
                </a>
                <button id="stat-assistant-new-btn" type="button"
                    class="text-xs bg-indigo-600 hover:bg-indigo-500 px-2.5 py-1.5 rounded focus:outline-none focus:ring-2 focus:ring-white"
                    aria-label="Mulai sesi percakapan baru">
                    Sesi Baru
                </button>
                <button id="stat-assistant-close-btn" type="button"
                    class="p-1.5 rounded hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-white"
                    aria-label="Tutup asisten statistik (Escape)">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        {{-- Baris Pengaturan Suara --}}
        <div class="px-4 py-2 bg-indigo-50 border-b border-indigo-100 flex items-center justify-between text-xs text-gray-700 gap-2">
            <label for="stat-assistant-autospeak" class="flex items-center gap-2 cursor-pointer select-none">
                <input id="stat-assistant-autospeak" type="checkbox"
                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <span>Otomatis putar suara Kore</span>
            </label>
            <span class="text-gray-600 shrink-0">
                <kbd class="px-1 py-0.5 bg-white border rounded">Alt+A</kbd>
                <kbd class="px-1 py-0.5 bg-white border rounded ml-1">Alt+M</kbd> Mic
            </span>
        </div>

        {{-- Area Pesan --}}
        <div id="stat-assistant-messages"
            class="flex-1 overflow-y-auto p-4 space-y-4 bg-gray-50"
            role="log" aria-live="polite" aria-relevant="additions" aria-label="Riwayat percakapan asisten statistik">

            {{-- Pesan Sambutan & Saran Cepat --}}
            <div id="stat-assistant-welcome" class="bg-white border border-gray-200 rounded-lg p-3.5 shadow-sm text-sm text-gray-800 space-y-3">
                <p>Halo! Anda dapat <strong>mengetik</strong>, menekan <strong>Alt + M</strong>, atau mengucapkan <strong>&ldquo;Tanya Statistik&rdquo;</strong> / <strong>&ldquo;Hai Asisten&rdquo;</strong> untuk bertanya lebih detail tentang dokumen maupun tren data BPS Sulawesi Utara.</p>
                <div class="flex flex-wrap gap-2" aria-label="Contoh pertanyaan cepat">
                    <button type="button" data-quick-prompt="Bagaimana tren inflasi tahun ini dari bulan ke bulan?"
                        class="stat-quick-btn text-left text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-800 px-3 py-1.5 rounded-full border border-indigo-200 transition">
                        Tren inflasi bulan ke bulan
                    </button>
                    <button type="button" data-quick-prompt="Cari dokumen kemiskinan Sulawesi Utara terbaru"
                        class="stat-quick-btn text-left text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-800 px-3 py-1.5 rounded-full border border-indigo-200 transition">
                        Data kemiskinan terbaru
                    </button>
                    <button type="button" data-quick-prompt="Jelaskan pertumbuhan ekonomi Sulawesi Utara terbaru"
                        class="stat-quick-btn text-left text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-800 px-3 py-1.5 rounded-full border border-indigo-200 transition">
                        Pertumbuhan ekonomi
                    </button>
                </div>
            </div>
        </div>

        {{-- Status / Error Live --}}
        <div id="stat-assistant-status" class="px-4 py-1.5 text-xs text-indigo-700 bg-indigo-50 border-t border-indigo-100 hidden" role="status" aria-live="polite"></div>

        {{-- Input Teks & Suara --}}
        <form id="stat-assistant-form" class="p-3 bg-white border-t border-gray-200 flex items-end gap-2">
            <div class="flex-1">
                <label for="stat-assistant-input" class="sr-only">Ketik pertanyaan statistik Anda</label>
                <textarea id="stat-assistant-input" rows="2" maxlength="400"
                    placeholder="Ketik pertanyaan statistik (maks 400 karakter)..."
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 resize-none"></textarea>
            </div>
            <button id="stat-assistant-mic-btn" type="button"
                class="p-3 rounded-lg border border-gray-300 bg-gray-100 hover:bg-gray-200 text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 shrink-0"
                aria-label="Rekam pertanyaan suara (Pintasan Alt + M)" aria-pressed="false">
                <i class="fas fa-microphone" aria-hidden="true"></i>
            </button>
            <button id="stat-assistant-send-btn" type="submit"
                class="px-4 py-3 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500 shrink-0"
                aria-label="Kirim pertanyaan">
                <i class="fas fa-paper-plane" aria-hidden="true"></i>
            </button>
        </form>
    </div>

    {{-- Audio element khusus suara balasan Kore --}}
    <audio id="stat-assistant-audio" class="hidden" preload="none"></audio>
</div>

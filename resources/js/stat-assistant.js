(function () {
  "use strict";

  const root = document.getElementById("stat-assistant-root");
  if (!root) return;

  const fab = document.getElementById("stat-assistant-fab");
  const drawer = document.getElementById("stat-assistant-drawer");
  const closeBtn = document.getElementById("stat-assistant-close-btn");
  const newBtn = document.getElementById("stat-assistant-new-btn");
  const contextEl = document.getElementById("stat-assistant-context");
  const autoSpeakCheckbox = document.getElementById("stat-assistant-autospeak");
  const messagesEl = document.getElementById("stat-assistant-messages");
  const welcomeCard = document.getElementById("stat-assistant-welcome");
  const statusEl = document.getElementById("stat-assistant-status");
  const form = document.getElementById("stat-assistant-form");
  const inputEl = document.getElementById("stat-assistant-input");
  const micBtn = document.getElementById("stat-assistant-mic-btn");
  const sendBtn = document.getElementById("stat-assistant-send-btn");
  const audioEl = document.getElementById("stat-assistant-audio");

  const csrfToken =
    document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

  let sessionUuid = localStorage.getItem("bps_assistant_session") || null;
  let historyLoaded = false;
  let activeDocumentUuid = null;
  let activeDocumentTitle = null;
  let isBusy = false;
  let mediaRecorder = null;
  let recordedChunks = [];
  let isRecording = false;
  let lastFocusedBeforeOpen = null;
  let activeAudioBtn = null;
  let activeAudioUrl = null;

  function stopHoverSpeech() {
    if ("speechSynthesis" in window) {
      window.speechSynthesis.cancel();
    }
  }

  function playAudioCue(type) {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;

    try {
      const ctx = new AudioCtx();
      const notes =
        type === "mic_start"
          ? [523.25, 659.25]
          : type === "mic_stop"
            ? [659.25, 440.0]
            : [587.33];

      notes.forEach((freq, i) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = "sine";
        osc.frequency.value = freq;
        const start = ctx.currentTime + i * 0.11;
        gain.gain.setValueAtTime(0.001, start);
        gain.gain.exponentialRampToValueAtTime(0.14, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.1);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(start);
        osc.stop(start + 0.11);
      });
    } catch {}
  }

  function pauseMainDocumentPlayer() {
    const playPauseBtn = document.getElementById("play-pause-btn");
    const icon = playPauseBtn?.querySelector("i");
    if (icon && icon.classList.contains("fa-pause")) {
      playPauseBtn.click();
    }
    const audioTags = document.querySelectorAll("audio");
    audioTags.forEach((el) => {
      if (el !== audioEl && !el.paused) {
        el.pause();
      }
    });
  }

  function resetActiveAudioButton() {
    if (activeAudioBtn) {
      activeAudioBtn.disabled = false;
      activeAudioBtn.setAttribute("aria-pressed", "false");
      activeAudioBtn.innerHTML =
        '<i class="fas fa-volume-up mr-1.5" aria-hidden="true"></i> Dengarkan Suara (Kore)';
      activeAudioBtn = null;
    }
    activeAudioUrl = null;
  }

  audioEl.addEventListener("ended", resetActiveAudioButton);
  audioEl.addEventListener("pause", () => {
    if (!audioEl.ended) {
      resetActiveAudioButton();
    }
  });

  function getDrawerFocusable() {
    const selector =
      'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return Array.from(drawer.querySelectorAll(selector)).filter(
      (el) => el.offsetParent !== null
    );
  }

  function openDrawer(options = {}) {
    lastFocusedBeforeOpen = document.activeElement;
    if (options.documentUuid) {
      activeDocumentUuid = options.documentUuid;
      activeDocumentTitle = options.documentTitle || "Dokumen terpilih";
      contextEl.textContent = `Konteks: ${activeDocumentTitle}`;
      contextEl.classList.remove("hidden");
    }

    drawer.classList.remove("hidden");
    requestAnimationFrame(() => {
      drawer.classList.remove("translate-x-full");
      inputEl.focus();
    });
    fab.setAttribute("aria-expanded", "true");

    if (sessionUuid && !historyLoaded) {
      loadSessionHistory();
    }

    if (options.startMic && !isRecording) {
      setTimeout(() => {
        if (!drawer.classList.contains("hidden") && !isRecording) {
          toggleMicRecording();
        }
      }, 350);
    }
  }

  function closeDrawer() {
    drawer.classList.add("translate-x-full");
    fab.setAttribute("aria-expanded", "false");
    setTimeout(() => drawer.classList.add("hidden"), 250);
    if (lastFocusedBeforeOpen && typeof lastFocusedBeforeOpen.focus === "function") {
      lastFocusedBeforeOpen.focus();
    }
    try {
      window.AudioStatistik?.Voice?.Search?.requestRecognition?.();
    } catch {}
  }

  function setStatus(text, isError = false) {
    if (!text) {
      statusEl.classList.add("hidden");
      statusEl.textContent = "";
      return;
    }
    statusEl.textContent = text;
    statusEl.classList.remove(
      "hidden",
      "text-red-700",
      "bg-red-50",
      "text-indigo-700",
      "bg-indigo-50"
    );
    if (isError) {
      statusEl.classList.add("text-red-700", "bg-red-50");
    } else {
      statusEl.classList.add("text-indigo-700", "bg-indigo-50");
    }
  }

  function appendUserBubble(text) {
    const wrap = document.createElement("div");
    wrap.className = "flex justify-end";
    const bubble = document.createElement("div");
    bubble.className =
      "max-w-[85%] bg-indigo-600 text-white rounded-lg px-3.5 py-2.5 text-sm shadow-sm";
    bubble.textContent = text;
    wrap.appendChild(bubble);
    messagesEl.appendChild(wrap);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  function playTrendSonification(series, itemEls = []) {
    if (!series || !Array.isArray(series.points) || series.points.length < 2) return;
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;

    stopHoverSpeech();
    pauseMainDocumentPlayer();
    if (!audioEl.paused) audioEl.pause();

    const ctx = new AudioCtx();
    const min = Math.min(...series.points);
    const max = Math.max(...series.points);
    const range = max - min || 1;
    const unit = series.unit || "";
    const firstLbl = series.labels?.[0] || "awal";
    const lastLbl = series.labels?.[series.points.length - 1] || "akhir";

    setStatus(
      `Memutar grafik nada (${firstLbl} s.d. ${lastLbl}). Terendah ${min} ${unit}, tertinggi ${max} ${unit}.`
    );

    const introDelay = 0.45;
    const step = 0.48;

    series.points.forEach((val, idx) => {
      const freq = 261.63 + ((val - min) / range) * (523.25 - 261.63);
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = "sine";
      osc.frequency.value = freq;
      const start = ctx.currentTime + introDelay + idx * step;
      gain.gain.setValueAtTime(0.001, start);
      gain.gain.exponentialRampToValueAtTime(0.22, start + 0.04);
      gain.gain.exponentialRampToValueAtTime(0.001, start + 0.36);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start(start);
      osc.stop(start + 0.38);

      setTimeout(() => {
        itemEls.forEach((el) => el.classList.remove("bg-amber-100", "font-semibold", "rounded", "px-1"));
        if (itemEls[idx]) {
          itemEls[idx].classList.add("bg-amber-100", "font-semibold", "rounded", "px-1");
        }
        const lbl = series.labels?.[idx] || `Titik ${idx + 1}`;
        setStatus(`Nada ${idx + 1}/${series.points.length}: ${lbl} = ${val} ${unit}`);
      }, (introDelay + idx * step) * 1000);
    });

    setTimeout(() => {
      itemEls.forEach((el) => el.classList.remove("bg-amber-100", "font-semibold", "rounded", "px-1"));
      setStatus("Grafik nada selesai diputar.");
    }, (introDelay + series.points.length * step + 0.2) * 1000);
  }

  async function playKoreAudio(audioUrl, btnEl) {
    if (!audioUrl) return;

    if (activeAudioUrl === audioUrl && !audioEl.paused) {
      audioEl.pause();
      audioEl.currentTime = 0;
      resetActiveAudioButton();
      setStatus("Pemutaran suara dihentikan.");
      return;
    }

    stopHoverSpeech();
    pauseMainDocumentPlayer();
    if (!audioEl.paused) {
      audioEl.pause();
    }
    resetActiveAudioButton();

    if (btnEl) {
      btnEl.disabled = true;
      btnEl.innerHTML =
        '<i class="fas fa-spinner fa-spin mr-1" aria-hidden="true"></i> Mengonversi Kore...';
    }
    setStatus("Menyiapkan suara Gemini Kore...");

    try {
      const res = await fetch(audioUrl, { headers: { Accept: "audio/mpeg,application/json" } });
      if (!res.ok) {
        const errData = await res.json().catch(() => ({}));
        throw new Error(errData.message || "Audio gagal dimuat.");
      }
      const blob = await res.blob();
      const objUrl = URL.createObjectURL(blob);
      audioEl.src = objUrl;
      activeAudioBtn = btnEl || null;
      activeAudioUrl = audioUrl;

      if (btnEl) {
        btnEl.disabled = false;
        btnEl.setAttribute("aria-pressed", "true");
        btnEl.innerHTML =
          '<i class="fas fa-stop mr-1.5" aria-hidden="true"></i> Hentikan Suara';
      }

      await audioEl.play();
      setStatus("");
    } catch (err) {
      resetActiveAudioButton();
      setStatus(err.message || "Gagal memutar suara Kore.", true);
    }
  }

  function appendAssistantBubble(msg, autoPlayAudio = false) {
    const wrap = document.createElement("div");
    wrap.className = "flex justify-start";

    const card = document.createElement("div");
    card.className =
      "max-w-[92%] bg-white border border-gray-200 rounded-lg p-3.5 shadow-sm text-sm text-gray-800 space-y-2.5";

    const body = document.createElement("div");
    body.className = "whitespace-pre-line leading-relaxed";
    body.textContent = msg.text_answer || "";
    card.appendChild(body);

    const seriesItemEls = [];
    if (msg.chart_series && Array.isArray(msg.chart_series.points) && msg.chart_series.points.length > 0) {
      const box = document.createElement("div");
      box.className = "bg-gray-50 border border-gray-200 rounded p-2 text-xs text-gray-700";
      const title = document.createElement("div");
      title.className = "font-semibold mb-1";
      title.textContent = msg.chart_series.label || "Data Tren";
      box.appendChild(title);

      const list = document.createElement("div");
      list.className = "grid grid-cols-2 gap-1";
      msg.chart_series.labels.forEach((lbl, idx) => {
        const item = document.createElement("div");
        item.textContent = `${lbl}: ${msg.chart_series.points[idx]} ${msg.chart_series.unit || ""}`;
        list.appendChild(item);
        seriesItemEls.push(item);
      });
      box.appendChild(list);
      card.appendChild(box);
    }

    const actions = document.createElement("div");
    actions.className = "flex flex-wrap gap-2 pt-1";

    let koreBtn = null;
    if (msg.audio_url) {
      koreBtn = document.createElement("button");
      koreBtn.type = "button";
      koreBtn.setAttribute("aria-pressed", "false");
      koreBtn.className =
        "inline-flex items-center text-xs bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 px-2.5 py-1.5 rounded-md font-medium focus:outline-none focus:ring-2 focus:ring-emerald-400";
      koreBtn.innerHTML =
        '<i class="fas fa-volume-up mr-1.5" aria-hidden="true"></i> Dengarkan Suara (Kore)';
      koreBtn.addEventListener("click", () => playKoreAudio(msg.audio_url, koreBtn));
      actions.appendChild(koreBtn);
    }

    if (msg.chart_series && Array.isArray(msg.chart_series.points) && msg.chart_series.points.length >= 2) {
      const sonifyBtn = document.createElement("button");
      sonifyBtn.type = "button";
      sonifyBtn.className =
        "inline-flex items-center text-xs bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 px-2.5 py-1.5 rounded-md font-medium focus:outline-none focus:ring-2 focus:ring-amber-400";
      sonifyBtn.innerHTML =
        '<i class="fas fa-wave-square mr-1.5" aria-hidden="true"></i> Putar Grafik Nada';
      sonifyBtn.addEventListener("click", () =>
        playTrendSonification(msg.chart_series, seriesItemEls)
      );
      actions.appendChild(sonifyBtn);
    }

    if (actions.children.length > 0) {
      card.appendChild(actions);
    }

    if (Array.isArray(msg.cited_documents) && msg.cited_documents.length > 0) {
      const refs = document.createElement("div");
      refs.className = "pt-1 border-t border-gray-100 space-y-1";
      const refTitle = document.createElement("div");
      refTitle.className = "text-[11px] font-semibold text-gray-500 uppercase";
      refTitle.textContent = "Sumber Dokumen:";
      refs.appendChild(refTitle);

      msg.cited_documents.forEach((doc) => {
        const a = document.createElement("a");
        a.href = doc.url || "#";
        a.className = "block text-xs text-indigo-600 hover:underline truncate";
        a.textContent = `• ${doc.title} (${doc.year || ""})`;
        refs.appendChild(a);
      });
      card.appendChild(refs);
    }

    if (Array.isArray(msg.follow_up_suggestions) && msg.follow_up_suggestions.length > 0) {
      const sugWrap = document.createElement("div");
      sugWrap.className = "flex flex-wrap gap-1.5 pt-1";
      msg.follow_up_suggestions.forEach((sug) => {
        const b = document.createElement("button");
        b.type = "button";
        b.className =
          "text-xs bg-gray-100 hover:bg-indigo-50 text-gray-700 hover:text-indigo-700 px-2.5 py-1 rounded-full border border-gray-200";
        b.textContent = sug;
        b.addEventListener("click", () => submitQuestion({ text: sug, inputMode: "text" }));
        sugWrap.appendChild(b);
      });
      card.appendChild(sugWrap);
    }

    wrap.appendChild(card);
    messagesEl.appendChild(wrap);
    messagesEl.scrollTop = messagesEl.scrollHeight;

    if (autoPlayAudio && koreBtn) {
      playKoreAudio(msg.audio_url, koreBtn);
    }
  }

  async function loadSessionHistory() {
    historyLoaded = true;
    if (!sessionUuid) return;

    try {
      const res = await fetch(`/assistant/history/${encodeURIComponent(sessionUuid)}`, {
        headers: { Accept: "application/json" },
      });
      if (!res.ok) {
        sessionUuid = null;
        localStorage.removeItem("bps_assistant_session");
        return;
      }
      const data = await res.json();
      if (data.success && Array.isArray(data.messages)) {
        data.messages.forEach((m) => {
          if (m.role === "user") {
            appendUserBubble(m.text_answer || "");
          } else {
            appendAssistantBubble(m, false);
          }
        });
      }
    } catch {}
  }

  async function submitQuestion({ text = "", audioBlob = null, inputMode = "text" }) {
    if (isBusy) return;
    const trimmed = (text || "").trim();
    if (!trimmed && !audioBlob) return;

    isBusy = true;
    sendBtn.disabled = true;
    inputEl.disabled = true;

    if (trimmed) {
      appendUserBubble(trimmed);
      inputEl.value = "";
    } else {
      appendUserBubble("🎤 [Pertanyaan Suara]");
    }

    setStatus("Sedang mencari data resmi BPS...");

    try {
      const fd = new FormData();
      if (trimmed) fd.append("text", trimmed);
      if (audioBlob) fd.append("audio", audioBlob, "question.webm");
      if (sessionUuid) fd.append("session_uuid", sessionUuid);
      if (activeDocumentUuid) fd.append("document_uuid", activeDocumentUuid);
      fd.append("input_mode", inputMode);

      const res = await fetch("/assistant/ask", {
        method: "POST",
        headers: {
          "X-CSRF-TOKEN": csrfToken,
          Accept: "application/json",
        },
        body: fd,
      });

      const data = await res.json().catch(() => ({}));

      if (!res.ok || !data.success) {
        setStatus(data.message || "Permintaan tidak dapat diproses saat ini.", true);
        return;
      }

      if (data.session_uuid) {
        sessionUuid = data.session_uuid;
        localStorage.setItem("bps_assistant_session", sessionUuid);
      }

      setStatus("");
      playAudioCue("answer_ready");
      const shouldAutoSpeak = autoSpeakCheckbox.checked || inputMode === "voice";
      appendAssistantBubble(data.message, shouldAutoSpeak);
    } catch (err) {
      setStatus("Koneksi terputus. Silakan coba lagi.", true);
    } finally {
      isBusy = false;
      sendBtn.disabled = false;
      inputEl.disabled = false;
      inputEl.focus();
    }
  }

  async function toggleMicRecording() {
    if (isRecording && mediaRecorder) {
      playAudioCue("mic_stop");
      mediaRecorder.stop();
      return;
    }

    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === "undefined") {
      setStatus(
        "Browser tidak mendukung rekam mikrofon langsung. Silakan ketik pertanyaan Anda.",
        true
      );
      return;
    }

    stopHoverSpeech();
    pauseMainDocumentPlayer();

    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      recordedChunks = [];
      mediaRecorder = new MediaRecorder(stream);

      mediaRecorder.ondataavailable = (e) => {
        if (e.data && e.data.size > 0) recordedChunks.push(e.data);
      };

      mediaRecorder.onstop = () => {
        isRecording = false;
        micBtn.setAttribute("aria-pressed", "false");
        micBtn.classList.remove("bg-red-600", "text-white");
        micBtn.classList.add("bg-gray-100", "text-gray-700");
        stream.getTracks().forEach((t) => t.stop());

        const blob = new Blob(recordedChunks, {
          type: mediaRecorder.mimeType || "audio/webm",
        });
        if (blob.size > 1000) {
          submitQuestion({ audioBlob: blob, inputMode: "voice" });
        } else {
          setStatus("Suara terlalu pendek. Silakan coba lagi.", true);
        }
      };

      isRecording = true;
      micBtn.setAttribute("aria-pressed", "true");
      micBtn.classList.remove("bg-gray-100", "text-gray-700");
      micBtn.classList.add("bg-red-600", "text-white");
      playAudioCue("mic_start");
      setStatus("Mendengarkan... Bicara sekarang, lalu tekan Alt+M atau ikon mikrofon untuk selesai.");
      mediaRecorder.start();

      setTimeout(() => {
        if (isRecording && mediaRecorder?.state === "recording") {
          playAudioCue("mic_stop");
          mediaRecorder.stop();
        }
      }, 15000);
    } catch (err) {
      setStatus("Izin mikrofon ditolak atau tidak tersedia.", true);
    }
  }

  // Event bindings
  fab.addEventListener("click", () => openDrawer());
  closeBtn.addEventListener("click", closeDrawer);

  newBtn.addEventListener("click", () => {
    sessionUuid = null;
    historyLoaded = false;
    localStorage.removeItem("bps_assistant_session");
    if (!audioEl.paused) {
      audioEl.pause();
    }
    resetActiveAudioButton();
    Array.from(messagesEl.children).forEach((child) => {
      if (child !== welcomeCard) child.remove();
    });
    setStatus("Sesi percakapan baru dimulai.");
    inputEl.focus();
  });

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    submitQuestion({ text: inputEl.value, inputMode: "text" });
  });

  inputEl.addEventListener("keydown", (e) => {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      submitQuestion({ text: inputEl.value, inputMode: "text" });
      return;
    }
    if (e.key !== "Escape" && !(e.altKey && (e.key.toLowerCase() === "a" || e.key.toLowerCase() === "m"))) {
      e.stopPropagation();
    }
  });

  micBtn.addEventListener("click", toggleMicRecording);

  root.querySelectorAll(".stat-quick-btn").forEach((btn) => {
    btn.addEventListener("click", () => {
      const q = btn.getAttribute("data-quick-prompt");
      if (q) submitQuestion({ text: q, inputMode: "text" });
    });
  });

  drawer.addEventListener("keydown", (e) => {
    if (e.key !== "Tab") return;
    const focusables = getDrawerFocusable();
    if (focusables.length === 0) return;

    const first = focusables[0];
    const last = focusables[focusables.length - 1];

    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  document.addEventListener("keydown", (e) => {
    const key = e.key.toLowerCase();
    if (e.altKey && key === "a") {
      e.preventDefault();
      if (drawer.classList.contains("hidden")) {
        openDrawer();
      } else {
        closeDrawer();
      }
    } else if (e.altKey && key === "m" && !drawer.classList.contains("hidden")) {
      e.preventDefault();
      toggleMicRecording();
    } else if (e.key === "Escape" && !drawer.classList.contains("hidden")) {
      closeDrawer();
    }
  });

  window.openStatAssistant = openDrawer;
})();

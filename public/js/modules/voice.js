/* Point 64 (Sprachnotizen): the microphone in the main menu. Click into any text field, press the microphone, speak;
 * press again or simply stop talking. The browser recognises the speech itself (js/speech-worker.js, Whisper) and the
 * text lands where the cursor was, as if typed – the field's own input/change handling saves it.
 * The button ([data-voice]) is only drawn when the speech packs are installed (SpeechController::ready()).
 */
(() => {
    const SILENCE_MS = 2000;      // this long quiet after speaking = done
    const MAX_MS = 120000;        // two minutes at most per note
    const QUIET = 0.015;          // RMS below this counts as quiet

    let target = null;            // { el, start, end } – the last text field and its cursor
    let recording = null;         // { stream, recorder, chunks, audio, timer, raf }
    let worker = null;
    let jobs = 0;
    const waiting = new Map();

    const editable = (el) => el instanceof HTMLTextAreaElement
        || (el instanceof HTMLInputElement && /^(text|search|email|url|tel|)$/.test(el.type) && !el.readOnly && !el.disabled)
        || (el instanceof HTMLElement && el.isContentEditable);

    const remember = (el) => {
        if (!editable(el)) return;
        if (el.isContentEditable) {
            const sel = window.getSelection();
            target = { el, range: sel && sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null };
        } else {
            target = { el, start: el.selectionStart ?? el.value.length, end: el.selectionEnd ?? el.value.length };
        }
    };
    // Another control outside the main menu takes the focus: no text field is active any more. (The menu itself – also
    // its toggle on the phone – does not count, so the microphone can be reached after clicking into a field.)
    document.addEventListener('focusin', (e) => {
        if (editable(e.target)) remember(e.target);
        else if (!e.target.closest?.('.side')) target = null;
    });
    document.addEventListener('selectionchange', () => remember(document.activeElement));
    document.addEventListener('keyup', (e) => remember(e.target));
    document.addEventListener('pointerup', (e) => remember(e.target));

    const toast = (text, error = false) => window.DocHamster?.toast?.(text, { error });

    const insert = (text) => {
        if (!target || !target.el.isConnected || text === '') return false;
        const el = target.el;
        el.focus();
        if (el.isContentEditable) {
            const sel = window.getSelection();
            if (target.range) { sel.removeAllRanges(); sel.addRange(target.range); }
            document.execCommand('insertText', false, text);
        } else {
            const before = el.value.slice(0, target.start);
            const spaced = (before !== '' && !/\s$/.test(before) ? ' ' : '') + text;
            el.setRangeText(spaced, target.start, target.end, 'end');
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
        remember(el);
        return true;
    };

    const recognise = (button, audio) => {
        if (!worker) {
            worker = new Worker(button.dataset.worker, { type: 'module' });
            worker.addEventListener('message', (e) => {
                if (e.data.loading) { toast(button.dataset.loading); return; }
                const done = waiting.get(e.data.id);
                waiting.delete(e.data.id);
                done?.(e.data);
            });
            worker.addEventListener('error', () => {
                waiting.forEach(done => done({ error: 'worker' }));
                waiting.clear();
                worker = null;
            });
        }
        const id = ++jobs;
        return new Promise((resolve) => {
            waiting.set(id, resolve);
            worker.postMessage({ id, models: button.dataset.models, model: button.dataset.model, engine: button.dataset.engine, language: button.dataset.language, audio }, [audio.buffer]);
        });
    };

    const state = (button, name) => {
        button.dataset.state = name;
        const label = button.dataset[name] ?? button.dataset.idle;
        button.setAttribute('aria-pressed', name === 'recording' ? 'true' : 'false');
        button.dataset.tooltip = label;
        button.setAttribute('aria-label', label);
        const text = button.querySelector('.nav-text');
        if (text) text.textContent = label;
    };

    const stop = () => {
        if (!recording) return;
        clearTimeout(recording.timer);
        cancelAnimationFrame(recording.raf);
        if (recording.recorder.state !== 'inactive') recording.recorder.stop();
    };

    const finish = async (button, chunks, stream, audio) => {
        stream.getTracks().forEach(t => t.stop());
        audio.close();
        recording = null;
        state(button, 'working');
        try {
            const blob = new Blob(chunks);
            const decoder = new AudioContext({ sampleRate: 16000 });
            const buffer = await decoder.decodeAudioData(await blob.arrayBuffer());
            decoder.close();
            const result = await recognise(button, buffer.getChannelData(0).slice());
            if (result.error) toast(button.dataset.failed, true);
            else if (!result.text) toast(button.dataset.nothing);
            else if (!insert(result.text)) toast(button.dataset.noField, true);
        } catch {
            toast(button.dataset.failed, true);
        }
        state(button, 'idle');
    };

    const start = async (button) => {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } });
        } catch {
            toast(button.dataset.denied, true);
            return;
        }
        const chunks = [];
        const recorder = new MediaRecorder(stream);
        const audio = new AudioContext();
        const analyser = audio.createAnalyser();
        analyser.fftSize = 2048;
        audio.createMediaStreamSource(stream).connect(analyser);
        const samples = new Float32Array(analyser.fftSize);
        let spoke = false;
        let quietSince = performance.now();
        recording = { recorder, timer: setTimeout(stop, MAX_MS), raf: 0 };
        // Stop by itself once the speaker has said something and then stayed quiet for a moment.
        const listen = () => {
            analyser.getFloatTimeDomainData(samples);
            const rms = Math.sqrt(samples.reduce((sum, v) => sum + v * v, 0) / samples.length);
            const now = performance.now();
            if (rms > QUIET) { spoke = true; quietSince = now; }
            if (spoke && now - quietSince > SILENCE_MS) { stop(); return; }
            recording.raf = requestAnimationFrame(listen);
        };
        recorder.addEventListener('dataavailable', (e) => e.data.size && chunks.push(e.data));
        recorder.addEventListener('stop', () => finish(button, chunks, stream, audio));
        recorder.start();
        state(button, 'recording');
        listen();
    };

    // The button keeps the focus in the text field (no focus change on press), so the cursor stays where it was.
    ['pointerdown', 'mousedown'].forEach(type => document.addEventListener(type, (e) => {
        if (e.target.closest?.('[data-voice]')) e.preventDefault();
    }));
    document.addEventListener('click', (e) => {
        const button = e.target.closest?.('[data-voice]');
        if (!button) return;
        e.preventDefault();
        if (recording) { stop(); return; }
        if (button.dataset.state === 'working') return;
        if (!target || !target.el.isConnected) { toast(button.dataset.noField, true); return; }
        start(button);
    });
})();

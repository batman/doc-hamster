/* Point 64 (Sprachnotizen): speech recognition in the browser – a module Web Worker running Whisper "base" with
 * transformers.js (Apache-2.0) on ONNX Runtime Web (MIT). Library, model and wasm come only from this server: the
 * installed speech packs (SpeechController); nothing goes to the internet. Started by modules/voice.js; not in
 * config/assets.php (it runs in its own thread).
 *
 * Messages in:  { id, engine, models, model, language, audio: Float32Array (16 kHz mono) }
 * Messages out: { id, text } or { id, error } – and { loading: true } while the model loads the first time.
 */
let recognizer = null; // Promise of the pipeline

const start = async (data) => {
    // The engine pack holds transformers.js itself; it is imported from there (D-051).
    const { env, pipeline } = await import(data.engine + 'transformers.min.js');
    env.allowRemoteModels = false;
    env.allowLocalModels = true;
    env.localModelPath = data.models;
    env.useBrowserCache = true;
    env.backends.onnx.wasm.wasmPaths = { mjs: data.engine + 'ort-wasm-simd-threaded.asyncify.mjs', wasm: data.engine + 'ort-wasm-simd-threaded.asyncify.wasm' };
    env.backends.onnx.wasm.numThreads = 1;
    env.backends.onnx.wasm.proxy = false;
    self.postMessage({ loading: true });
    return pipeline('automatic-speech-recognition', data.model, { dtype: 'q8', device: 'wasm' });
};

self.addEventListener('message', async (event) => {
    const data = event.data;
    try {
        if (!recognizer) {
            recognizer = start(data);
            recognizer.catch(() => { recognizer = null; });
        }
        const run = await recognizer;
        // The language of the user's docHamster: without it Whisper tends to answer in English (a translation).
        const result = await run(data.audio, { task: 'transcribe', language: data.language || null, chunk_length_s: 30, stride_length_s: 5 });
        self.postMessage({ id: data.id, text: String(result?.text ?? '').trim() });
    } catch (error) {
        self.postMessage({ id: data.id, error: String(error?.message ?? error) });
    }
});

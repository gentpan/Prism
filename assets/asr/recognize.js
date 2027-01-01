// One dedicated worker per dictation. Terminating it releases the entire WASM heap.
// Only the three fixed, same-origin engine files are eligible for persistent storage.
const cacheName = 'prism-tinyasr-zh-c2e03f2'
let baseURL
async function asset(name) {
    const url = new URL(name, baseURL)
    let cache
    try {
        cache = await caches.open(cacheName)
        const saved = await cache.match(url)
        if (saved) return saved
    } catch {} // Storage may be unavailable in private browsing.
    const response = await fetch(url, {mode:'same-origin'})
    if (!response.ok) throw Error(name)
    if (cache) cache.put(url, response.clone()).catch(() => {})
    return response
}

let engine, model
function allocate(bytes) {
    const address = engine.tinyasr_alloc(bytes.length)
    new Uint8Array(engine.memory.buffer, address, bytes.length).set(bytes)
    return address
}

async function unpack(name, size) {
    const response = await asset(name)
    const body = response.headers.get('content-encoding') === 'gzip'
        ? response.body : response.body.pipeThrough(new DecompressionStream('gzip'))
    const reader = body.getReader()
    // Inflate directly into the model buffer instead of keeping a second copy.
    const base = engine.tinyasr_alloc(size)
    let offset = 0, percent = 0
    while (true) {
        const {done, value} = await reader.read()
        if (done) break
        if (offset + value.length > size) throw Error(name)
        new Uint8Array(engine.memory.buffer, base + offset, value.length).set(value)
        offset += value.length
        if (name === 'zh.tzf.gz' && Math.floor(offset * 100 / size) > percent) {
            percent = Math.floor(offset * 100 / size)
            postMessage({percent})
        }
    }
    if (offset !== size) throw Error(name)
    return base
}

async function load() {
    const wasm = await (await asset('tinyasr.wasm')).arrayBuffer()
    const {instance} = await WebAssembly.instantiate(wasm, {env:{now:() => performance.now()/1000}})
    engine = instance.exports
    const zhSize = 49852403, vadSize = 2204103
    const weights = await unpack('zh.tzf.gz', zhSize)
    const vad = await unpack('silero_vad.onnx.gz', vadSize)
    model = engine.tinyasr_load(weights, zhSize, vad, vadSize, 0, 0)
    engine.tinyasr_dealloc(weights, zhSize)
    engine.tinyasr_dealloc(vad, vadSize)
    if (!model) throw Error('TinyASR')
}

function recognize(input) {
    // Keep the first and last syllables away from the decoder window edges.
    // Only lift quiet recordings, never drive a transient into clipping.
    let peak = 0
    for (const value of input) peak = Math.max(peak, Math.abs(value))
    if (peak < .001) return ''
    const gain = Math.min(4, .9 / peak)
    const samples = new Float32Array(input.length + 1600 + 3200)
    for (let i=0; i<input.length; i++) samples[i+1600] = input[i] * gain
    const lang = allocate(new TextEncoder().encode('zh-Hans\0'))
    const file = engine.tinyasr_file_new(model, lang, 4, 0, 0)
    if (!file) throw Error('zh-Hans')
    const decoder = new TextDecoder()
    let text = ''
    function readWords() {
        for (let p; (p = engine.tinyasr_file_next(file));) {
            const bytes = new Uint8Array(engine.memory.buffer)
            const words = JSON.parse(decoder.decode(bytes.subarray(p, bytes.indexOf(0,p))))
            for (const word of words) text += (text && !word.join ? ' ' : '') + word.text
        }
    }
    const buffer = engine.tinyasr_alloc(80000 * 4)
    for (let i = 0; i < samples.length; i += 80000) {
        const chunk = samples.subarray(i, i + 80000)
        new Float32Array(engine.memory.buffer, buffer, chunk.length).set(chunk)
        engine.tinyasr_file_push(file, buffer, chunk.length)
        readWords()
    }
    engine.tinyasr_file_finish(file)
    readWords()
    engine.tinyasr_file_free(file)
    return text.trim().replace(/，$/u, '。')
}

self.onmessage = async ({data}) => {
    try {
        if (typeof data === 'string') {
            baseURL = data
            await load()
            postMessage({ready:true})
        } else postMessage({text:recognize(data)})
    } catch {
        if (!model) {
            try { await caches.delete(cacheName) } catch {}
        }
        postMessage({error:true})
    }
}

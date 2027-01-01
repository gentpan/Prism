// Never send audio to a third party, a redirect or a different model on failure.
let endpoint
self.onmessage = async ({data}) => {
    try {
        if (typeof data === 'string') {
            if (endpoint || !['/prism-asr/qwen/recognize', '/prism-asr/paraformer/recognize'].includes(data)) {
                throw Error('Invalid endpoint')
            }
            endpoint = data
            return postMessage({ready:true})
        }
        if (!endpoint || !(data instanceof Float32Array) || !data.length || data.length > 60 * 16000) {
            throw Error('Invalid audio')
        }
        const response = await fetch(endpoint, {
            method:'POST', mode:'same-origin', credentials:'omit', redirect:'error',
            cache:'no-store', referrerPolicy:'strict-origin',
            headers:{'Content-Type':'application/octet-stream'}, body:data
        })
        if (!response.ok) throw Error('ASR unavailable')
        const {text} = await response.json()
        if (typeof text !== 'string') throw Error('Invalid transcript')
        postMessage({text:text.trim()})
    } catch {
        postMessage({error:true})
    }
}

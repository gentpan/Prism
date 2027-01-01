// Transfer uncompressed mono frames, including the last partial block on stop.
class PrismCapture extends AudioWorkletProcessor {
    constructor(){
        super()
        this.buffer=new Float32Array(4096)
        this.used=0
        this.port.onmessage=()=>{
            if(this.used)this.port.postMessage(this.buffer.slice(0,this.used))
            this.port.postMessage(null)
            this.done=true
        }
    }
    process(inputs){
        if(this.done)return false
        const samples=inputs[0]?.[0]
        if(!samples)return true
        for(const value of samples){
            this.buffer[this.used++]=value
            if(this.used===this.buffer.length){
                this.port.postMessage(this.buffer,[this.buffer.buffer])
                this.buffer=new Float32Array(4096)
                this.used=0
            }
        }
        return true
    }
}
registerProcessor('prism-capture',PrismCapture)

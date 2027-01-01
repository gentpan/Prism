import {useLayoutEffect,useRef,useState} from 'react'
import {Mic,Square} from 'lucide-react'
import {GlassTooltip} from './glass/glass-tooltip'
import {toast} from './toast'

const limit=60
function release(stream){
    stream?.getTracks().forEach(track=>track.stop())
}

export function supportsDictation({asr,worker,asrLocal}){
    return asr && worker && new URL(asr,location.href).origin===location.origin &&
        new URL(worker,location.href).origin===location.origin && window.isSecureContext &&
        navigator.mediaDevices?.getUserMedia && (window.MediaRecorder || window.AudioWorkletNode) && window.OfflineAudioContext &&
        window.Worker && (!asrLocal || (window.DecompressionStream && window.WebAssembly))
}

export function Dictation({input,assets,onBusy}){
    const current=useRef(null)
    const [phase,setPhase]=useState('')
    const [progress,setProgress]=useState(0)
    const [seconds,setSeconds]=useState(0)

    function finish(task,message){
        if(!task || current.current!==task)return
        current.current=null
        clearTimeout(task.timeout)
        clearInterval(task.clock)
        task.worker?.terminate()
        task.context?.close()
        clearTimeout(task.loadTimer)
        release(task.stream)
        setPhase('')
        onBusy(false)
        if(message)toast.error(message)
    }
    useLayoutEffect(()=>{
        const cancel=()=>finish(current.current)
        const escape=e=>{if(e.key==='Escape')cancel()}
        const hide=()=>{if(document.hidden)cancel()}
        document.addEventListener('visibilitychange',hide)
        document.addEventListener('keydown',escape)
        window.addEventListener('pagehide',cancel)
        return ()=>{
            document.removeEventListener('visibilitychange',hide)
            document.removeEventListener('keydown',escape)
            window.removeEventListener('pagehide',cancel)
            cancel()
        }
    },[])

    function insert(task,text){
        if(!text)return finish(task,'没有听清，请靠近麦克风再试。')
        if(input.maxLength>=0 && input.value.length+text.length>input.maxLength){
            return finish(task,'评论字数超出限制，请缩短后再试。')
        }
        // Keep both existing text and edits made while the model was loading.
        const caret=input.selectionEnd
        input.setRangeText(text,caret,caret,'end')
        input.dispatchEvent(new Event('input',{bubbles:true}))
        finish(task)
        input.focus({preventScroll:true})
    }

    function transcribe(task){
        if(task!==current.current || !task.samples)return
        if(!task.ready)return setPhase('loading')
        setPhase('processing')
        task.timeout=setTimeout(()=>finish(task,'识别超时，请重试。'),30000)
        task.worker.postMessage(task.samples,[task.samples.buffer])
    }
    function complete(task){
        if(!task || task.stopped || task!==current.current)return
        task.stopped=true
        clearInterval(task.clock)
        clearTimeout(task.timeout)
        setPhase('processing')
        task.timeout=setTimeout(()=>finish(task,'录音处理超时，请重试。'),12000)
        task.flush()
    }

    async function record(task){
        setPhase('permission')
        try{
            // Start capture independently of the model download, on the user's tap.
            if(window.AudioContext && window.AudioWorkletNode){
                try{
                    const ctx=task.context=new AudioContext()
                    await Promise.all([ctx.resume(),ctx.audioWorklet.addModule(assets.capture)])
                }catch{
                    task.context?.close()
                    task.context=null
                }
            }
            if(current.current!==task)return
            const stream=await navigator.mediaDevices.getUserMedia({audio:{
                channelCount:1,noiseSuppression:true,echoCancellation:true,autoGainControl:true
            }})
            if(current.current!==task)return release(stream)
            task.stream=stream
            const failed=()=>finish(task,'录音中断，请检查麦克风。')
            stream.getAudioTracks()[0].onended=failed
            const parts=[]
            const ctx=task.context
            if(ctx){
                const node=new AudioWorkletNode(ctx,'prism-capture',{channelCount:1,channelCountMode:'explicit'})
                node.onprocessorerror=failed
                node.port.onmessage=async({data})=>{
                    if(current.current!==task)return
                    if(data)return parts.push(data)
                    release(stream)
                    ctx.close()
                    task.context=null
                    try{
                        const count=parts.reduce((n,chunk)=>n+chunk.length,0)
                        const offline=new OfflineAudioContext(1,Math.ceil(count*16000/ctx.sampleRate),16000)
                        const buffer=offline.createBuffer(1,count,ctx.sampleRate)
                        let offset=0
                        for(const chunk of parts){
                            buffer.copyToChannel(chunk,0,offset)
                            offset+=chunk.length
                        }
                        const source=offline.createBufferSource()
                        source.buffer=buffer
                        source.connect(offline.destination)
                        source.start()
                        const audio=await offline.startRendering()
                        clearTimeout(task.timeout)
                        task.samples=audio.getChannelData(0).slice(0,limit*16000)
                        transcribe(task)
                    }catch{failed()}
                }
                ctx.createMediaStreamSource(stream).connect(node)
                node.connect(ctx.destination) // Processor leaves the output silent.
                task.flush=()=>node.port.postMessage('flush')
            }else{
                const recorder=new MediaRecorder(stream,{audioBitsPerSecond:128000})
                recorder.onerror=failed
                recorder.ondataavailable=e=>{if(e.data.size)parts.push(e.data)}
                recorder.onstop=async()=>{
                    if(current.current!==task)return
                    if(!task.stopped)return failed()
                    try{
                        const bytes=await new Blob(parts).arrayBuffer()
                        const audio=await new OfflineAudioContext(1,1,16000).decodeAudioData(bytes)
                        clearTimeout(task.timeout)
                        task.samples=audio.getChannelData(0).slice(0,limit*16000)
                        transcribe(task)
                    }catch{failed()}
                }
                recorder.start()
                task.flush=()=>{recorder.stop();release(stream)}
            }
            const started=performance.now()
            setSeconds(0)
            setPhase('recording')
            task.clock=setInterval(()=>setSeconds(Math.floor((performance.now()-started)/1000)),1000)
            task.timeout=setTimeout(()=>complete(task),limit*1000)
        }catch(e){
            finish(task,e.name==='NotAllowedError'?'请允许本站使用麦克风后重试。':'无法录音，请检查麦克风和浏览器设置。')
        }
    }
    function start(){
        if(input.readOnly || current.current)return
        document.dispatchEvent(new Event('prism:dictation'))
        const task=current.current={}
        onBusy(true)
        setPhase('loading')
        setProgress(0)
        const failed=()=>finish(task,task.stopped?'语音识别失败，请重试。':'无法加载语音模型，请稍后重试。')
        try{
            const worker=task.worker=new Worker(assets.worker)
            task.loadTimer=setTimeout(failed,120000)
            worker.onerror=failed
            worker.onmessage=({data})=>{
                if(current.current!==task)return
                if(data.error)failed()
                else if(data.ready){clearTimeout(task.loadTimer);task.ready=true;transcribe(task)}
                else if(data.percent)setProgress(data.percent)
                else insert(task,data.text)
            }
            worker.postMessage(assets.asr)
            record(task)
        }catch{failed()}
    }
    if(!phase)return <span className="dictation prism-ui">
        <GlassTooltip content={assets.asrHint}>
            <button type="button" className="voice-start" aria-label="语音输入" onClick={start}>
                <Mic size={21} strokeWidth={1.8}/>
            </button>
        </GlassTooltip>
    </span>

    const recording=phase==='recording'
    const status={loading:progress?'加载中文模型 '+progress+'%':'正在准备语音输入…',
        permission:'请允许使用麦克风',recording:'录音中',processing:'正在识别…'}
    return <span className="dictation prism-ui is-active">
        {recording && <button type="button" className="voice-stop" onClick={()=>complete(current.current)}>
            <Square fill="currentColor" size={13}/>完成
        </button>}
        <span role="status">{status[phase]}</span>
        {recording && <span className="voice-time">{seconds>=60?'1:00':'0:'+String(seconds).padStart(2,'0')} / 1:00</span>}
        <button type="button" className="voice-cancel" onClick={()=>finish(current.current)}>取消</button>
    </span>
}

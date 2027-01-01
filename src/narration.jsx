import {useLayoutEffect,useRef,useState} from 'react'
import {Pause,Play,Square,Volume2} from 'lucide-react'
import {toast} from './toast'

const synth=window.speechSynthesis
function localVoice(){
    const voices=synth?.getVoices().filter(v=>v.localService && /^(zh|yue)(-|_|$)/i.test(v.lang))||[]
    const voice=voices.find(v=>/^zh[-_]CN$/i.test(v.lang))||voices[0]
    return voice?{voice}:null
}

function paragraphs(element){
    const lines=[]
    const skip='script,style,pre,code,form,button,nav,iframe,video,audio,[hidden],[aria-hidden=true],.screen-reader-text,.awaiting,.page-links'
    const tree=document.createTreeWalker(element,NodeFilter.SHOW_TEXT)
    let block
    while(tree.nextNode()){
        const parent=tree.currentNode.parentElement
        const value=tree.currentNode.textContent
        if(!value.trim() || parent.closest(skip) || !parent.getClientRects().length)continue
        const container=parent.closest('p,li,h1,h2,h3,h4,h5,h6,blockquote,figcaption,td,th,div')
        if(!lines.length || block!==container)lines.push('')
        lines[lines.length-1]+=value
        block=container
    }
    const parts=[]
    for(const line of lines){
        let start=0
        // Some device voices ignore punctuation. Keep the marks for intonation
        // and schedule a break even when the engine returns immediately.
        for(const m of line.matchAll(/(?:[，、；：。！？…!?;]|[,.:](?!\d))+[”’」』）》"']*|\n+|$/gu)){
            const end=m.index+m[0].length
            const phrase=line.slice(start,end).trim()
            start=end
            if(!phrase)continue
            const pause=/[。！？…!?.]/u.test(m[0])?620:/[；：;:]/u.test(m[0])?460:280
            for(const chunk of phrase.match(/.{1,120}/gu)||[])parts.push({text:chunk,pause:120})
            if(parts.length)parts.at(-1).pause=pause
        }
        if(parts.length)parts.at(-1).pause=900
    }
    return parts
}

export function mountNarration(mount){
    const article=document.querySelector('.reader>article .article-listen')
    const prose=document.querySelector('.article-body>.prose')
    if(article && prose)mount(article).render(<Narration prose={prose} audio={article.dataset.audio}/>)
}

function Narration({prose,audio}){
    const [device,setDevice]=useState(localVoice)
    const playing=useRef(null)
    const [active,setActive]=useState(false)
    const [paused,setPaused]=useState(false)
    function stop(){
        const task=playing.current
        if(!task)return
        playing.current=null
        if(task.audio){
            task.audio.pause()
            task.audio.removeAttribute('src')
            task.audio.load()
        }else{
            clearTimeout(task.timer)
            synth.cancel()
            if(synth.paused)synth.resume()
        }
        setActive(false)
        setPaused(false)
    }
    useLayoutEffect(()=>{
        const update=()=>setDevice(localVoice())
        synth?.addEventListener('voiceschanged',update)
        window.addEventListener('pagehide',stop)
        document.addEventListener('prism:dictation',stop)
        return ()=>{
            synth?.removeEventListener('voiceschanged',update)
            window.removeEventListener('pagehide',stop)
            document.removeEventListener('prism:dictation',stop)
            stop()
        }
    },[])

    function start(){
        stop()
        if(document.querySelector('.dictation.is-active'))return toast.error('请先完成或取消语音输入。')
        const task=playing.current={}
        setActive(true)
        const done=()=>{if(playing.current===task)stop()}
        task.failed=()=>{
            if(playing.current!==task)return
            done()
            toast.error('暂时无法朗读，请稍后重试。')
        }
        if(audio){
            const player=task.audio=new Audio(audio)
            player.onended=done
            player.onerror=task.failed
            player.play().catch(task.failed)
            return
        }
        const lines=paragraphs(prose)
        let index=0
        function next(){
            if(playing.current!==task)return
            if(index>=lines.length)return done()
            task.waiting=false
            const {text,pause}=lines[index++]
            const part=task.part=new SpeechSynthesisUtterance(text)
            part.voice=device.voice
            part.lang=device.voice.lang
            part.onend=()=>{
                if(playing.current!==task)return
                if(index===lines.length)return done()
                task.waiting=true
                if(!task.hold)task.timer=setTimeout(next,pause)
            }
            part.onerror=task.failed
            synth.speak(part)
        }
        task.next=next
        next()
    }
    function toggle(){
        const task=playing.current
        if(!task)return
        if(task.audio){
            if(paused)task.audio.play().catch(task.failed)
            else task.audio.pause()
        }else{
            task.hold=!paused
            if(task.waiting){
                clearTimeout(task.timer)
                if(paused)task.next()
            }else if(paused)synth.resume()
            else synth.pause()
        }
        setPaused(!paused)
    }
    if(!audio && !device)return null
    const verb=active?paused?'继续':'暂停':'朗读'
    const Icon=active?paused?Play:Pause:Volume2
    return <span className="narrator" data-active={active||undefined}>
        <button type="button" aria-label={verb+'文章'} title={verb+'文章'} onClick={active?toggle:start}>
            <Icon size={16}/><span>{verb}</span>
        </button>
        {active && <button type="button" aria-label="停止朗读文章" title="停止朗读" onClick={stop}>
            <Square size={12} fill="currentColor"/>
        </button>}
    </span>
}

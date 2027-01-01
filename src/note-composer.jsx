import {createPortal} from 'react-dom'
import {useEffect,useRef,useState} from 'react'
import {Check,Link2,Hash,ImagePlus,LocateFixed,MapPin,SquarePen,X} from 'lucide-react'
import {GlassButton} from './glass/glass-button'
import {GlassLayer} from './glass/glass-layer'
import {LoadingRing,showSubmitProgress} from './loading'
import {locateWeather} from './weather'

// Work on text nodes only. Keep fragment URLs, code, media and existing links intact.
const keyword=/(?<![\w/#＃])(?:#|＃)[\p{L}\p{N}_][\p{L}\p{M}\p{N}_-]*/gu
function Keyword({text}){
    return <span className="note-keyword" data-glass-host="">
        <GlassLayer surface="liquid" material="tinted" tint={.94} swell={false} pull={false}/>
        {text}
    </span>
}

export function decorateKeywords(prose,mount){
    const saved=new Set(JSON.parse(prose.dataset.keywords || '[]'))
    const archive=prose.closest('.note-stream').dataset.archive
    const walk=document.createTreeWalker(prose,NodeFilter.SHOW_TEXT)
    const nodes=[]
    while(walk.nextNode()){
        const node=walk.currentNode
        if(/[#＃]/.test(node.data) && !node.parentElement.closest('a,code,pre,script,style,textarea,button,svg,.note-keyword'))nodes.push(node)
    }
    for(const node of nodes){
        let i=0
        for(const match of node.data.matchAll(keyword)){
            const word=match[0].slice(1)
            const badge=document.createElement(saved.has(word)?'a':'span')
            if(saved.has(word)){
                const url=new URL(archive,location.href)
                url.searchParams.set('note_tag',word)
                badge.href=url.href
            }
            badge.className='prism-ui note-keyword-slot'
            node.before(node.data.slice(i,match.index),badge)
            mount(badge).render(<Keyword text={match[0]}/>)
            i=match.index+match[0].length
        }
        if(i)node.data=node.data.slice(i)
    }
}

function Photo({file,remove}){
    const img=useRef(null)
    useEffect(()=>{
        if(file.url){
            img.current.src=file.url
            return
        }
        const url=URL.createObjectURL(file)
        img.current.src=url
        return ()=>URL.revokeObjectURL(url)
    },[file])
    return <div className="compose-photo">
        <img ref={img} referrerPolicy="no-referrer" alt={file.name || file.alt || '网址图片'} data-no-zoom="true"/>
        <button type="button" aria-label={'移除 '+(file.name || file.alt || '网址图片')} onClick={remove}><X size={15}/></button>
    </div>
}

export function NoteComposer({config,send}){
    const dialog=useRef(null),editor=useRef(null),files=useRef(null)
    const [text,setText]=useState('')
    const [photos,setPhotos]=useState([])
    const [adding,setAdding]=useState(false)
    const [links,setLinks]=useState('')
    const [weather,setWeather]=useState(null)
    const [locating,setLocating]=useState(false)
    const [error,setError]=useState('')
    const [phase,setPhase]=useState('')
    const keywords=[...new Set(text.match(keyword))]
    function addLinks(){
        const rows=links.trim().split(/\r?\n/).map(s=>s.trim()).filter(Boolean)
        if(!rows.length)return
        if(photos.length+rows.length>config.maxPhotos)return setError('最多添加 '+config.maxPhotos+' 张图片。')
        const items=[]
        for(const row of rows){
            const md=row.match(/^!\[([^\]]*)\]\((https?:\/\/\S+)\)$/i)
            const raw=md?md[2]:row
            try{
                const url=new URL(raw)
                if(!/^https?:$/.test(url.protocol) || url.username || url.password || /\s/.test(raw))throw Error()
                items.push({url:url.href,alt:md?.[1] || ''})
            }catch{return setError('请检查图片网址，每行填写一个 HTTP 或 HTTPS 链接。')}
        }
        setError('')
        setPhotos([...photos,...items])
        setLinks('')
        setAdding(false)
    }
    const empty=!text.trim() && !photos.length
    function addFiles(event){
        const next=Array.from(event.target.files)
        event.target.value=''
        if(photos.length+next.length>config.maxPhotos)return setError('最多上传 '+config.maxPhotos+' 张图片。')
        if(next.some(file=>file.size>config.maxBytes))return setError('每张图片不能超过 '+Math.round(config.maxBytes/1048576)+' MB。')
        if(next.some(file=>!/^image\/(jpeg|gif|webp|png)$/.test(file.type)))return setError('请选择 JPG、PNG、WebP 或 GIF 图片。')
        setError('')
        setPhotos([...photos,...next])
    }
    function addHash(){
        const field=editor.current
        const start=field.selectionStart
        const prefix=start && !/\s/.test(text[start-1])?' #':'#'
        field.setRangeText(prefix,start,start,'end')
        setText(field.value)
        field.focus()
    }
    async function locate(){
        setError('')
        if(!navigator.geolocation || !window.isSecureContext)return setError('当前浏览器无法定位，可以手动填写地点。')
        setLocating(true)
        try{setWeather(await locateWeather())}
        catch(e){setError(e.code===1?'未获定位权限，可以手动填写地点。':'未能获取天气，可以手动填写地点或稍后重试。')}
        finally{setLocating(false)}
    }
    async function publish(event){
        event.preventDefault()
        if(empty || phase || locating)return
        const body=new FormData(event.currentTarget)
        body.set('action','prism_publish_note')
        body.set('nonce',config.nonce)
        body.set('photos',JSON.stringify(photos.map(file=>file.url?file:null)))
        if(weather)body.set('weather',JSON.stringify(weather))
        photos.forEach((file,i)=>{if(!file.url)body.append('photo_'+i,file)})
        setError('')
        setPhase('pending')
        const started=performance.now()
        try{
            const {id}=await send(config.ajax,body)
            await showSubmitProgress(started)
            setPhase('success')
            setTimeout(()=>{
                if(!dialog.current?.isConnected)return
                const destination=config.url+'#note-'+id
                if(location.href.split('#')[0]===config.url){
                    history.replaceState(history.state,'',destination)
                    location.reload()
                }else location.assign(destination)
            },850)
        }catch(e){
            setPhase('')
            setError(e instanceof TypeError?'网络异常，请检查发布状态后重试。':e.message)
        }
    }
    return <>
        <GlassButton className="compose-primary" material="tinted" tint={.94} icon={<SquarePen/>} iconPosition="start"
            aria-haspopup="dialog" onClick={()=>{dialog.current.showModal();editor.current.focus()}}>发布说说</GlassButton>
        {createPortal(<dialog ref={dialog} className="prism-ui comment-dialog compose-dialog" aria-labelledby="compose-title"
            onCancel={event=>{if(phase)event.preventDefault()}}>
            <form onSubmit={publish}>
                <header><h2 id="compose-title">发布说说</h2>
                    <button type="button" aria-label="关闭" disabled={!!phase} onClick={()=>dialog.current.close()}><X size={20}/></button>
                </header>
                <fieldset disabled={!!phase}>
                    <textarea ref={editor} name="text" aria-label="说说内容" placeholder="此刻在想什么？输入 # 添加关键词" value={text} onChange={event=>setText(event.target.value)}/>
                    {keywords.length>0 && <div className="compose-tags" aria-label="关键词">{keywords.map(word=><Keyword key={word} text={word}/>)}</div>}
                    {photos.length>0 && <div className="compose-photos">{photos.map((file,i)=>
                        <Photo key={i} file={file} remove={()=>{setPhotos(photos.filter((_,n)=>i!==n));setError('')}}/>)}</div>}
                    <div className="compose-tools">
                        {config.maxBytes>0 && config.maxPhotos>0 && <>
                            <input ref={files} type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden onChange={addFiles}/>
                            <button type="button" onClick={()=>files.current.click()} disabled={photos.length>=config.maxPhotos}>
                                <ImagePlus/>图片{photos.length?' '+photos.length+'/'+config.maxPhotos:''}
                            </button>
                        </>}
                        <button type="button" aria-expanded={adding} onClick={()=>{setAdding(!adding);setError('')}} disabled={!adding && photos.length>=config.maxPhotos}>
                            <Link2/>图片网址
                        </button>
                        <button type="button" onClick={addHash}><Hash/>关键词</button>
                    </div>
                    {adding && <div className="compose-links">
                        <textarea aria-label="图片网址" autoFocus rows={2} value={links} onChange={event=>setLinks(event.target.value)}
                            onKeyDown={event=>{if(event.key==='Enter' && !event.nativeEvent.isComposing && (event.ctrlKey||event.metaKey)){event.preventDefault();addLinks()}}}
                            placeholder="每行一个网址，也可粘贴 ![描述](图片网址)"/>
                        <button type="button" disabled={!links.trim()} onClick={addLinks}>添加</button>
                    </div>}
                    <div className="compose-row">
                        <label htmlFor="compose-place"><MapPin/>地点</label>
                        <input id="compose-place" name="place" maxLength={80} placeholder="公开地点（选填）"/>
                        {weather?<button type="button" aria-label="移除天气" onClick={()=>setWeather(null)}>
                            {config.weather[weather.kind]} {weather.temperature}°C <X/>
                        </button>:<button type="button" onClick={locate} disabled={locating}>
                            {locating?<LoadingRing/>:<LocateFixed/>}定位取天气
                        </button>}
                    </div>
                    <small>定位仅向 Open-Meteo 提供约 0.1° 精度的坐标，公开显示天气和手填地点。</small>
                </fieldset>
                <footer>
                    <span role="status">{error}</span>
                    <button type="submit" className="compose-primary" data-phase={phase} aria-label={phase==='success'?'已发布':phase?'正在发布':'发布'}
                        disabled={!!phase || empty || locating || !!(adding && links.trim())}>{phase==='success'?<Check/>:phase?<LoadingRing/>:'发布'}</button>
                </footer>
            </form>
        </dialog>,document.body)}
    </>
}

import {createPortal} from 'react-dom'
import {useEffect,useRef,useState} from 'react'
import {Check,Link2,Hash,ImagePlus,LocateFixed,MapPin,SquarePen,X} from 'lucide-react'
import {GlassButton} from './glass/glass-button'
import {LoadingRing,showSubmitProgress} from './loading'
import {DialogClose} from './optics'
import {locateWeather} from './weather'

// Work on text nodes only. Keep fragment URLs, code, media and existing links intact.
const keyword=/(?<![\w/#＃])(?:#|＃)[\p{L}\p{N}_][\p{L}\p{M}\p{N}_-]*/gu
export function Keyword({text,href}){
    const label=<><span className="note-hash">#</span>{text}</>
    return href?<a className="note-keyword" href={href}>{label}</a>:<span className="note-keyword">{label}</span>
}

export function extractKeywords(prose,archive){
    const saved=new Set(JSON.parse(prose.dataset.keywords || '[]'))
    const words=new Set()
    const paragraphs=new Set()
    const walk=document.createTreeWalker(prose,NodeFilter.SHOW_TEXT)
    while(walk.nextNode()){
        const node=walk.currentNode
        if(!/[#＃]/.test(node.data) || node.parentElement.closest('a,code,pre,script,style,textarea,button,svg'))continue
        const remaining=node.data.replace(keyword,match=>{
            words.add(match.slice(1))
            return ''
        })
        if(remaining===node.data)continue
        node.data=remaining
        const paragraph=node.parentElement.closest('p')
        if(paragraph)paragraphs.add(paragraph)
    }
    // Remove standalone tag lines before grouping photos. Preserve media and embeds.
    for(const p of paragraphs){
        if(!p.textContent.trim() && !p.querySelector(':not(br,strong,em,b,i,span)'))p.remove()
    }
    return Array.from(words,text=>{
        if(!saved.has(text))return {text}
        const url=new URL(archive,location.href)
        url.searchParams.set('note_tag',text)
        return {text,href:url.href}
    })
}

function Photo({file,remove}){
    const img=useRef(null)
    const [loading,setLoading]=useState(true)
    useEffect(()=>{
        setLoading(true)
        if(file.url){
            img.current.src=file.url
            return
        }
        const url=URL.createObjectURL(file)
        img.current.src=url
        return ()=>URL.revokeObjectURL(url)
    },[file])
    return <div className="compose-photo">
        <img ref={img} referrerPolicy="no-referrer" alt={file.name || file.alt || '网址图片'} data-no-zoom="true"
            onLoad={()=>setLoading(false)} onError={()=>setLoading(false)}/>
        {loading && <span className="compose-photo-loading"><LoadingRing/></span>}
        <button type="button" aria-label={'移除 '+(file.name || file.alt || '网址图片')} onClick={remove}><X size={15}/></button>
    </div>
}

export function NoteComposer({config,send}){
    const dialog=useRef(null),editor=useRef(null),files=useRef(null)
    const [text,setText]=useState('')
    const [photos,setPhotos]=useState([])
    const [adding,setAdding]=useState(false)
    const [links,setLinks]=useState('')
    const [place,setPlace]=useState('')
    const [weather,setWeather]=useState(null)
    const [locating,setLocating]=useState(false)
    const [error,setError]=useState('')
    const [phase,setPhase]=useState('')
    const [progress,setProgress]=useState(null)
    const localCount=photos.filter(file=>!file.url).length
    const uploading=phase==='pending' && localCount>0 && progress!==100
    const percent=uploading && progress!==null ? progress+'%' : ''
    const status=uploading?'正在上传 '+localCount+' 张图片':phase==='pending'?'正在发布':phase==='success'?'已发布':'发布'
    const keywords=[...new Set((text.match(keyword) || []).map(tag=>tag.slice(1)))]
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
        try{
            const result=await locateWeather(!place.trim())
            if(result.place)setPlace(result.place)
            setWeather(result.weather)
            setError(result.message)
        }
        catch(e){setError(e.code===1?'未获定位权限，可以手动填写地点。':'定位失败，可以手动填写地点或稍后重试。')}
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
        setProgress(null)
        setPhase('pending')
        const started=performance.now()
        try{
            const {id}=await send(config.ajax,body,localCount?setProgress:undefined)
            if(!id)throw new Error('未能确认发布结果，请刷新查看。')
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
                    <DialogClose label="关闭发布说说" disabled={!!phase} onClick={()=>dialog.current.close()}/>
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
                        <input id="compose-place" name="place" maxLength={80} placeholder="公开地点（选填）" disabled={locating}
                            value={place} onChange={e=>{setPlace(e.target.value);setError('')}}/>
                        {weather?<button type="button" aria-label="移除天气" onClick={()=>setWeather(null)}>
                            {config.weather[weather.kind]} {weather.temperature}°C <X/>
                        </button>:<button type="button" onClick={locate} disabled={locating}>
                            {locating?<LoadingRing/>:<LocateFixed/>}{locating?'定位中':'使用定位'}
                        </button>}
                    </div>
                </fieldset>
                <footer>
                    <span role="status">{uploading?status:error}</span>
                    <button type="submit" className="compose-primary" data-phase={phase} aria-label={percent?status+'，'+percent:status}
                        disabled={!!phase || empty || locating || !!(adding && links.trim())}>
                        {phase==='success'?<Check/>:phase?<><LoadingRing/>{uploading?percent || '上传中':'发布中'}</>:'发布'}
                    </button>
                </footer>
            </form>
        </dialog>,document.body)}
    </>
}

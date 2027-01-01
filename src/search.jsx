import {roundGlass} from './optics'
import {useLayoutEffect,useRef,useState} from 'react'
import {FileText,Files,Folder,Search,X} from 'lucide-react'
import {GlassSearch} from './glass/glass-search'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassButton} from './glass/glass-button'
import {navigate} from './navigation'

function searchLayers(endpoint){
    const layer = (subtype,label,icon)=>({
        value:subtype,label,icon,
        async search(query,signal){
            await new Promise(resolve=>setTimeout(resolve,180))
            if(signal.aborted)return []
            const url=new URL(endpoint)
            const params={type:subtype==='category'?'term':'post',subtype,search:query.trim(),per_page:6,_fields:'title,url'}
            for(const [key,value] of Object.entries(params))url.searchParams.set(key,value)
            const response=await fetch(url,{signal})
            if(!response.ok)return []
            const results=await response.json()
            return results.filter(item=>item.url && new URL(item.url).origin===location.origin).map(item=>({
                value:item.url,
                label:new DOMParser().parseFromString(item.title,'text/html').body.textContent || '无标题'
            }))
        }
    })
    return [layer('post','文章',<FileText/>),layer('page','页面',<Files/>),layer('category','分类',<Folder/>)]
}

export function InlineSearch({endpoint,action,query,onClose}){
    const [open,setOpen]=useState(!!onClose)
    const [layers]=useState(()=>searchLayers(endpoint))
    const area=useRef(null)
    useLayoutEffect(()=>{
        if(!open)return
        const el=area.current
        const input=el.querySelector('input')
        input.focus({preventScroll:true})
        input.select()
        if(onClose){input.enterKeyHint="search";return}
        function dismiss(event){
            if(!el.contains(event.target))setOpen(false)
        }
        document.addEventListener('pointerdown',dismiss,true)
        document.addEventListener('focusin',dismiss)
        return ()=>{
            document.removeEventListener('pointerdown',dismiss,true)
            document.removeEventListener('focusin',dismiss)
        }
    },[open])

    function close(){
        if(onClose)return onClose()
        setOpen(false)
        area.current.querySelector('.tool').focus({preventScroll:true})
    }
    function submit(){
        const text=area.current.querySelector('input').value.trim()
        if(!text)return close()
        const url=new URL(action)
        url.searchParams.set('s',text)
        navigate(url)
    }
    return <div ref={area} className="inline-search" role="search"
        onKeyDownCapture={event=>{
            if(!open || event.nativeEvent.isComposing)return
            if(event.key==='Escape'){
                event.preventDefault()
                event.stopPropagation()
                close()
            }else if(event.key==='Enter' && event.target.tagName==='INPUT' && !event.target.getAttribute('aria-activedescendant')){
                event.preventDefault()
                event.stopPropagation()
                submit()
            }
        }}>
        <div id="lookup" hidden={!open}>
            {open && <GlassSearch className="query" label="搜索文章" placeholder="搜索站内内容"
                initialQuery={query} layers={layers} layersAfter={750} limit={12} arrive tempo="quick"
                empty="未找到结果，按回车搜索全站" onAction={item=>navigate(item.value)}/>}
        </div>
        {onClose?<GlassButton {...roundGlass} className="tool" aria-label="关闭搜索" onClick={close}><X/></GlassButton>:
        <GlassTooltip side="bottom" disabled={open}>
            <GlassButton {...(!open && roundGlass)} size="lg" aria-label="搜索" className="tool"
                material={open?'tinted':'clear'} aria-expanded={open} aria-controls="lookup"
                onClick={()=>open?submit():setOpen(true)}><Search/></GlassButton>
        </GlassTooltip>}
    </div>
}

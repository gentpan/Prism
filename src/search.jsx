import {useEffect,useLayoutEffect,useRef,useState} from 'react'
import {createPortal} from 'react-dom'
import {ArrowRight,ArrowUpRight,Clock3,CornerDownLeft,FileText,Files,Folder,Hash,Search,X} from 'lucide-react'
import {roundGlass} from './optics'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassButton} from './glass/glass-button'
import {navigate} from './navigation'

const types={
    all:['全部',Search],post:['文章',FileText],page:['页面',Files],
    category:['分类',Folder],post_tag:['标签',Hash]
}
const historyKey='prism-search-history'
function historyItems(){
    try{
        const saved=JSON.parse(localStorage.getItem(historyKey))
        if(Array.isArray(saved))return saved.filter(s=>typeof s==='string' && s.trim() && s.length<=100).slice(0,5)
    }catch{}
    return []
}
function saveHistory(items){
    try{
        if(items.length)localStorage.setItem(historyKey,JSON.stringify(items))
        else localStorage.removeItem(historyKey)
    }catch{}
}

async function lookup(endpoint,params,signal){
    const url=new URL(endpoint)
    for(const [key,value] of Object.entries(params))url.searchParams.set(key,value)
    const response=await fetch(url,{signal})
    if(!response.ok)throw Error()
    const data=await response.json()
    const decoder=document.createElement('textarea')
    function plain(html){
        decoder.innerHTML=html.replace(/<[^>]*>/g,' ')
        return decoder.value.replace(/\s+/g,' ').trim()
    }
    return data.flatMap(item=>{
        const href=item.url||item.link
        if(!href)return []
        const url=new URL(href,location.href)
        if(url.origin!==location.origin)return []
        const sizes=item._embedded?.['wp:featuredmedia']?.[0]?.media_details?.sizes
        const photo=Object.values(sizes||{}).filter(image=>image.width<=480 || image.filesize<100000)
            .sort((a,b)=>a.width-b.width)[0]?.source_url
        const kind=item.subtype||item.type||'post'
        const label=plain(typeof item.title==='string'?item.title:item.title?.rendered||'')||'无标题'
        const excerpt=plain(item.excerpt?.rendered||'')
        return [{url:url.href,label,excerpt,kind:Object.hasOwn(types,kind)?kind:'post',
            date:item.date?.slice(0,10).replaceAll('-','.'),photo}]
    })
}

function useResults(endpoint,latest,term,composing){
    const [state,setState]=useState({})
    const [retry,setRetry]=useState(0)
    useEffect(()=>{
        if(composing)return
        const controller=new AbortController()
        const {signal}=controller
        let disposed=false
        const timer=setTimeout(async()=>{
            const params={search:term,per_page:12,_fields:'title,url,type,subtype'}
            const requests=term?[
                lookup(latest,{...params,orderby:'relevance',_fields:'title,date,link,excerpt'},signal),
                lookup(endpoint,{...params,type:'post',subtype:'page'},signal),
                lookup(endpoint,{...params,type:'term',subtype:'category,post_tag'},signal)
            ]:[lookup(latest,{per_page:4,_embed:'wp:featuredmedia',_fields:'title,date,link,_links,_embedded'},signal)]
            const timeout=setTimeout(()=>controller.abort(),8500)
            const results=await Promise.allSettled(requests)
            clearTimeout(timeout)
            if(disposed)return
            const items=results.flatMap(r=>r.value||[])
            if(term){
                const needle=term.toLowerCase()
                const rank=item=>item.label.toLowerCase()===needle?0:item.label.toLowerCase().includes(needle)?1:2
                items.sort((a,b)=>rank(a)-rank(b))
            }
            setState({term,items,failed:results.some(r=>r.status==='rejected')})
        },term?230:0)
        return ()=>{disposed=true;clearTimeout(timer);controller.abort()}
    },[endpoint,latest,term,composing,retry])
    const ready=state.term===term && !composing
    return {items:ready?state.items:[],loading:!ready,failed:ready&&state.failed,
        reload(){setState({});setRetry(v=>v+1)}}
}

function Highlight({label,term}){
    if(!term)return label
    const start=label.toLowerCase().indexOf(term.toLowerCase())
    if(start===-1)return label
    return <>{label.slice(0,start)}<mark>{label.slice(start,start+term.length)}</mark>{label.slice(start+term.length)}</>
}

export function SearchButton({open,onOpen}){
    return <div className="inline-search">
        <GlassTooltip side="bottom" disabled={open}>
            <GlassButton {...(!open&&roundGlass)} size="lg" aria-label="搜索" className="tool"
                material={open?'tinted':'clear'} aria-expanded={open} aria-controls="lookup"
                aria-haspopup="dialog" aria-keyshortcuts="Control+k Meta+k /" onClick={onOpen}>
                <Search className="pm-search" aria-hidden="true">
                    <path className="pm-star" opacity="0" stroke="none" fill="currentColor" d="M20 1Q20.5 4.9 24 5.4Q20.5 5.9 20 9.8Q19.5 4.9 16 5.4Q19.5 4.9 20 1Z"/>
                </Search>
            </GlassButton>
        </GlassTooltip>
    </div>
}

export function SearchDialog({endpoint,latest,action,query,topics,onClose}){
    const [text,setText]=useState(query)
    const [composing,setComposing]=useState(false)
    const [scope,setScope]=useState('all')
    const [selected,select]=useState(-1)
    const [history,setHistory]=useState(historyItems)
    const dialog=useRef(null),input=useRef(null),scroll=useRef(null)
    const term=text.trim()
    const {items,loading,failed,reload}=useResults(endpoint,latest,term,composing)
    const rows=items.filter(item=>scope==='all'||item.kind===scope)
    const current=rows[selected]

    useLayoutEffect(()=>{
        const modal=dialog.current
        const returnFocus=document.querySelector('.actions [aria-controls=lookup]') ||
            document.querySelector('[data-reader-bar=reading] .reader-menu') ||
            document.querySelector('.primary [aria-controls=prism-more]')
        modal.showModal()
        input.current.focus({preventScroll:true})
        input.current.select()
        const viewport=window.visualViewport
        function resize(){
            modal.style.setProperty('--search-height',viewport.height+'px')
            modal.style.setProperty('--search-offset',viewport.offsetTop+'px')
        }
        if(viewport){
            resize()
            viewport.addEventListener('resize',resize)
            viewport.addEventListener('scroll',resize)
        }
        return ()=>{
            viewport?.removeEventListener('resize',resize)
            viewport?.removeEventListener('scroll',resize)
            modal.close()
            // WebKit releases the page's inert state after closing the dialog.
            requestAnimationFrame(()=>{
                if(document.activeElement===document.body && returnFocus?.isConnected)returnFocus.focus({preventScroll:true})
            })
        }
    },[])
    useLayoutEffect(()=>{
        if(selected>=0)dialog.current.querySelector('#hit-'+selected)?.scrollIntoView({block:'nearest'})
        else scroll.current.scrollTop=0
    },[selected,scope,term])
    function edit(value){
        setText(value)
        select(-1)
        if(!value.trim())setScope('all')
        input.current.focus({preventScroll:true})
    }
    function go(url){
        if(term && term.length<=100)saveHistory([term,...history.filter(s=>s!==term)].slice(0,5))
        onClose()
        navigate(url)
    }
    function submit(){
        if(!term)return
        const url=new URL(action)
        url.searchParams.set('s',term)
        go(url)
    }
    function keyDown(event){
        if(event.nativeEvent.isComposing || composing || event.keyCode===229)return
        if(event.key==='Enter'){
            event.preventDefault()
            if(current)go(current.url)
            else submit()
        }else if(rows.length && ['ArrowUp','ArrowDown'].includes(event.key)){
            event.preventDefault()
            select(event.key==='ArrowDown'?(selected+1)%rows.length:selected<=0?rows.length-1:selected-1)
        }
    }
    return createPortal(<dialog id="lookup" ref={dialog} className="search-dialog prism-ui" aria-label="站内搜索"
        onCancel={event=>{event.preventDefault();if(!composing)onClose()}}
        onClick={event=>{if(event.target===dialog.current)onClose()}}>
        <div className="search-pane">
            <div className="search-line" role="search">
                <Search className="pm-query-lens" aria-hidden="true"/>
                <input ref={input} type="text" maxLength={100} role="combobox" aria-label="站内搜索" placeholder="搜索文章、页面、分类和标签"
                    aria-controls="search-hits" aria-expanded="true" aria-autocomplete="list"
                    aria-activedescendant={current?'hit-'+selected:undefined} autoComplete="off" enterKeyHint="search"
                    value={text} onChange={e=>edit(e.target.value)} onKeyDown={keyDown}
                    onCompositionStart={()=>setComposing(true)} onCompositionEnd={()=>setComposing(false)}/>
                {text && <button className="search-clear" onClick={()=>edit('')}>清空</button>}
                <button className="search-close" aria-label="关闭搜索" onClick={onClose}><X/></button>
            </div>
            {term && <div className="search-scopes" role="group" aria-label="筛选结果">
                {Object.entries(types).map(([key,[label]])=><button key={key} aria-pressed={key===scope}
                    onClick={()=>{setScope(key);select(-1);input.current.focus({preventScroll:true})}}>{label}</button>)}
            </div>}
            <div className="search-scroll" ref={scroll}>
                {!term && history.length>0 && <section>
                    <h2>最近搜索<button onClick={()=>{saveHistory([]);setHistory([])}}>清除记录</button></h2>
                    <div className="search-chips">{history.map(word=><button key={word} onClick={()=>edit(word)}>
                        <Clock3/><span>{word}</span></button>)}</div>
                </section>}
                {!term && topics.length>0 && <section>
                    <h2>浏览分类</h2>
                    <div className="search-chips">{topics.map(({url,label})=><button key={url} onClick={()=>go(url)}>
                        <Hash/><span>{label}</span></button>)}</div>
                </section>}
                <section>
                    <h2 aria-live="polite">{term?(loading?'正在搜索…':'快速匹配 · '+rows.length):'最新文章'}</h2>
                    {failed && <div className="search-notice">{items.length?'部分内容未能加载':'暂时无法加载内容'}<button onClick={reload}>重试</button></div>}
                    {!failed && !loading && !rows.length && <div className="search-empty">
                        <Search aria-hidden="true"/>
                        <strong>{term?'没有找到匹配的内容':'暂无文章'}</strong>
                        {scope!=='all'?<button onClick={()=>{setScope('all');input.current.focus({preventScroll:true})}}>查看全部类型</button>:term&&'试试更短的关键词'}
                    </div>}
                    <div id="search-hits" role="listbox" aria-label={term?'匹配结果':'最新文章'} aria-busy={loading}>
                        {rows.map(({kind,label,url,date,photo,excerpt},i)=>{
                            const [type,Icon]=types[kind]
                            return <a key={url} href={url} id={'hit-'+i} role="option" aria-selected={i===selected} tabIndex={-1}
                                onClick={e=>{
                                    if(e.metaKey||e.ctrlKey||e.shiftKey||e.altKey)return
                                    e.preventDefault()
                                    go(url)
                                }}>
                                {photo?<img src={photo} alt="" decoding="async"/>:<Icon aria-hidden="true"/>}
                                <span><Highlight label={label} term={term}/>
                                    {excerpt && <span className="hit-excerpt"><Highlight label={excerpt} term={term}/></span>}
                                </span>
                                <small>{date||type}</small>
                                {i===selected?<CornerDownLeft/>:<ArrowUpRight/>}
                            </a>
                        })}
                    </div>
                    {loading && !composing && <div className="search-loading" aria-label="加载中"><i/><i/><i/></div>}
                </section>
            </div>
            <div className="search-foot">
                <span><kbd>↑</kbd><kbd>↓</kbd> 选择　<kbd>↵</kbd> 打开　<kbd>Esc</kbd> 关闭</span>
                {term?<button onClick={submit}>搜索全站 <ArrowRight/></button>:<span className="search-shortcut"><kbd>{/Mac|iPhone|iPad/.test(navigator.platform)?'⌘':'Ctrl'}</kbd><kbd>K</kbd> 快速搜索</span>}
            </div>
        </div>
    </dialog>,document.body)
}

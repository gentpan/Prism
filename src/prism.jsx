import {watchSubscriptions} from './discovery'
import {createPortal} from 'react-dom'
import {enhanceArticle} from './article'
import {articleLinks,categoryLabel,enhanceContent} from './content'
import {Dictation,supportsDictation} from './dictation'
import {createRoot} from 'react-dom/client'
import {useLayoutEffect,useRef,useState,useSyncExternalStore} from 'react'
import {House, Archive, Camera, UserRound, BookOpen, ArrowUp, Sun, Moon, Rss, Check, Send, LayoutGrid, List} from 'lucide-react'
import {CommentSubmit,sendForm} from './comment-submit'
import {LoadingRing,showSubmitProgress} from './loading'
import {toast} from './toast'
import {GlassTooltip} from './glass/glass-tooltip'
import './calendar'
import {GlassLayer} from './glass/glass-layer'
import {initNotes} from './notes'
import {initStats} from './stats'
import {initDiscussion} from './discussion'
import {HeaderNavigation,visibleLinks} from './header-navigation'
import {startNavigation} from './navigation'
import {roundGlass,commentGlass} from './optics'
import {watchImages} from './images'
import {flushSync} from 'react-dom'
import {GlassButton} from './glass/glass-button'
import {GlassTabs} from './glass/glass-tabs'

const $ = selector=>document.querySelector(selector)
const read = key=>{try{return localStorage.getItem('prism-'+key)}catch{return null}}
function save(key,value){try{localStorage.setItem('prism-'+key,value)}catch{}}
const root = document.documentElement
const isNight=()=>root.hasAttribute('data-night')
const nightListeners=new Set()
function subscribeNight(notify){
    nightListeners.add(notify)
    return ()=>nightListeners.delete(notify)
}
function useNight(){
    return useSyncExternalStore(subscribeNight,isNight)
}
function toggleNight(){
    const night=root.toggleAttribute('data-night')
    root.dataset.theme=night?'dark':'light'
    save('night',night?'yes':'no')
    nightListeners.forEach(notify=>notify())
}

const narrow=matchMedia('(max-width: 920px)')

function shareArticle(event){
    if(event.button!==0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)return
    event.preventDefault()
    const width=Math.min(600,screen.availWidth),height=Math.min(640,screen.availHeight)
    const left=Math.round(screenX+(outerWidth-width)/2),top=Math.round(screenY+(outerHeight-height)/2)
    const popup=window.open('about:blank','_blank',`popup,width=${width},height=${height},left=${left},top=${top}`)
    if(!popup)return toast.error('请允许此网站打开分享弹窗。')
    popup.opener=null
    const policy=popup.document.createElement('meta')
    policy.name='referrer'
    policy.content='no-referrer'
    popup.document.head.append(policy)
    popup.location.replace(event.currentTarget.href)
}

async function copyPage(event){
    const button=event.currentTarget
    if(button.dataset.copied)return
    try {
        await navigator.clipboard.writeText(button.closest('.credit-source').querySelector('a').href)
        if(!button.isConnected)return
        button.dataset.copied='true'
        button.removeAttribute('title')
        button.setAttribute('aria-label','复制成功')
        setTimeout(()=>{
            delete button.dataset.copied
            button.title='复制链接'
            button.setAttribute('aria-label','复制文章链接')
        },2000)
        toast.success('复制成功',{description:document.title})
    } catch {
        toast.error('无法复制链接',{description:'请从浏览器地址栏手动复制。'})
    }
}

// PJAX updates the contents of these roots without discarding their glass layers.
const navRoot=createRoot($('.primary'))
function revealFallback(img){
    if(!img)return
    if(img.complete){
        if(!img.naturalWidth)img.remove()
    }else img.addEventListener('error',()=>img.remove(),{once:true})
}
revealFallback($('.brand img'))
const actions=$('.actions')
const footer=$('.footer-tools')
const footerRoot=createRoot(footer)
createRoot($('.back-to-top')).render(<BackToTop/>)

function FeedButton({feed,menu=false}){
    const [hover,setHover]=useState(false)
    const [copied,setCopied]=useState(false)
    const timer=useRef()
    useLayoutEffect(()=>()=>clearTimeout(timer.current),[])
    async function copyFeed(event){
        const button=event.currentTarget
        try{
            await navigator.clipboard.writeText(feed)
            if(!button.isConnected)return
            setCopied(true)
            clearTimeout(timer.current)
            timer.current=setTimeout(()=>setCopied(false),2200)
        }catch{
            setCopied(false)
            toast.error('请手动复制 RSS 地址',{description:feed})
        }
    }
    if(menu)return <button type="button" onClick={copyFeed} aria-live="polite">
        {copied?<Check/>:<Rss/>}{copied?'RSS 地址已复制':'复制 RSS 地址'}
    </button>
    return <GlassTooltip pinned={copied}>
        <GlassButton {...(!copied && !hover && roundGlass)} material={copied||hover?'tinted':'clear'} className="tool feed-copy" data-copied={copied}
            data-hover={hover} onPointerEnter={e=>setHover(e.pointerType==='mouse')} onPointerLeave={()=>setHover(false)}
            aria-label={copied?'RSS 地址已复制':'复制 RSS 地址'} onClick={copyFeed}>
            {copied?<Check strokeWidth={3}/>:<Rss/>}
        </GlassButton>
    </GlassTooltip>
}
function BackToTop(){
    const night=useNight()
    const [show,setShow]=useState(false)
    useLayoutEffect(()=>{
        const onScroll=()=>setShow(window.scrollY>150)
        function syncViewport(){
            if(narrow.matches){
                window.removeEventListener('scroll',onScroll)
                setShow(false)
            }else{
                window.addEventListener('scroll',onScroll,{passive:true})
                onScroll()
            }
        }
        syncViewport()
        document.addEventListener('prism:loaded',syncViewport)
        narrow.addEventListener('change',syncViewport)
        return ()=>{
            document.removeEventListener('prism:loaded',syncViewport)
            narrow.removeEventListener('change',syncViewport)
            window.removeEventListener('scroll',onScroll)
        }
    },[])
    return show && <GlassTooltip key={String(night)}>
        <GlassButton {...roundGlass} className="tool" aria-label="回到顶部" onClick={()=>{
            window.scrollTo({top:0,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
        }}><ArrowUp/></GlassButton>
    </GlassTooltip>
}

function subscribeNarrow(notify){
    narrow.addEventListener('change',notify)
    return ()=>narrow.removeEventListener('change',notify)
}
function FooterTools({feed,socials,onNightChange}){
    const mobile=useSyncExternalStore(subscribeNarrow,()=>narrow.matches)
    const night=useNight()
    const lastNight=useRef(night)
    useLayoutEffect(()=>{
        if(lastNight.current===night)return
        lastNight.current=night
        onNightChange(night)
    },[night])
    if(mobile && !socials.length)return null
    const modeLabel = night?'浅色模式':'深色模式'
    return <>
        <div className="footer-buttons">
            {socials.map(({name,url,icon},index)=><GlassTooltip key={index}>
                <GlassButton {...roundGlass} asChild className="tool social-link" aria-label={name}>
                    <a href={url} target="_blank" rel="me noopener noreferrer">
                        <span aria-hidden="true" ref={el=>{if(el)el.replaceChildren(icon)}}/>
                    </a>
                </GlassButton>
            </GlassTooltip>)}
            {!mobile && <>
                <GlassTooltip><GlassButton {...roundGlass} className="tool" aria-label={modeLabel} onClick={toggleNight}>
                    {night?<Sun/>:<Moon/>}
                </GlassButton></GlassTooltip>
                <FeedButton feed={feed}/>
            </>}
        </div>
    </>
}

function layoutFooterFriends(){
    const list=$('.foot-friend-list')
    if(!list || !window.ResizeObserver)return
    const links=[...list.children]
    function fit(){
        const width=list.getBoundingClientRect().width
        const gap=parseFloat(getComputedStyle(list).columnGap)
        const widths=links.map(link=>link.getBoundingClientRect().width)
        let used=0, count=0
        // Keep the shuffled order, trying shorter names if one doesn't fit.
        links.forEach((link,i)=>{
            const fits=used+count*gap+widths[i]<=width
            link.toggleAttribute('data-overflow',!fits)
            if(fits){
                used+=widths[i]
                count++
            }
        })
        if(count>1)list.style.setProperty('--dot-offset',(used-width)/(2*(count-1))+'px')
        list.dataset.fitted=''
    }
    fit()
    const observer=new ResizeObserver(fit)
    observer.observe(list)
    for(const link of links)observer.observe(link)
    return ()=>observer.disconnect()
}

function layoutWaterfall(){
    const grid=$('.home-feed[data-feed=masonry] .stream-items')
    if(!grid || !window.ResizeObserver)return
    const observer=new ResizeObserver(entries=>{
        for(const {target} of entries){
            target.style.gridRowEnd='span '+Math.ceil(target.getBoundingClientRect().height+18)
        }
        grid.dataset.arranged=''
    })
    for(const item of grid.querySelectorAll('.stream-item'))observer.observe(item)
    return ()=>observer.disconnect()
}

function RelatedRefresh({onShuffle}){
    const [busy,setBusy]=useState(false)
    useLayoutEffect(()=>{
        if(!busy)return
        const timer=setTimeout(()=>{
            onShuffle()
            setBusy(false)
        },500)
        return ()=>clearTimeout(timer)
    },[busy,onShuffle])
    return <GlassButton {...commentGlass} surface="liquid" size="sm" tempo="quick" className="tool related-refresh"
        aria-label="换一批相关文章" aria-busy={busy} aria-disabled={busy} onClick={()=>setBusy(true)}>
        {busy?<LoadingRing begin="-0.45s"/>:<span className="refresh-icon" aria-hidden="true"/>}
    </GlassButton>
}

// The end cards snap to the scroll limits, the optional middle card to the center.
function watchRelatedPosts(mount){
    const row=document.querySelector('.post-continue .post-related')
    if(!row || row.childElementCount<2)return
    const cards=Array.from(row.children)
    const refresh=row.previousElementSibling.querySelector('.related-action')
    for(const card of cards.slice(3))card.remove()
    const dots=document.createElement('span')
    dots.className='related-dots'
    dots.setAttribute('aria-hidden','true')
    for(const card of row.children)dots.append(document.createElement('i'))
    row.previousElementSibling.insertBefore(dots,refresh)
    let current
    function update(){
        const range=row.scrollWidth-row.clientWidth
        const progress=range>0?Math.min(1,Math.abs(row.scrollLeft)/range):0
        const next=dots.children[Math.round(progress*(dots.childElementCount-1))]
        if(next===current)return
        current?.classList.remove('is-current')
        next.classList.add('is-current')
        current=next
    }
    function shuffle(){
        // Rotate by the number of fresh cards available, up to a full row.
        cards.push(...cards.splice(0,Math.min(3,cards.length-3)))
        const batch=cards.slice(0,3)
        for(const card of batch)card.hidden=false
        row.replaceChildren(...batch)
        row.scrollLeft=0
        update()
        if(!matchMedia('(prefers-reduced-motion: reduce)').matches){
            row.animate([{opacity:.5},{opacity:1}],{duration:220,easing:'ease-out'})
        }
    }
    if(refresh)mount(refresh).render(<RelatedRefresh onShuffle={shuffle}/>)
    update()
    const resize=new ResizeObserver(update)
    resize.observe(row)
    row.addEventListener('scroll',update,{passive:true})
    return ()=>{
        resize.disconnect()
        row.removeEventListener('scroll',update)
        dots.remove()
    }
}

function initPage(source=document){
    document.querySelectorAll(':is(.profile-photo,.identity-face,.comment-portrait) img').forEach(revealFallback)
    const roots=[]
    let stopNotes,stopVisits
    function mount(element){
        const widget=createRoot(element)
        roots.push(widget)
        return widget
    }
    flushSync(()=>{
        renderPage(mount,source)
        stopNotes=initNotes(mount)
        stopVisits=initStats(mount)
        // Add glass to the server-rendered page links without moving focus or replacing anchors.
        for(const track of document.querySelectorAll('.prism-pages .page-track')){
            const current=track.querySelector('.current')
            const glass=document.createElement('span')
            track.after(glass)
            track.dataset.glassHost=''
            mount(glass).render(<>
                {createPortal(<GlassLayer {...commentGlass} surface="liquid" swell={false} pull={false}/>,track)}
                {current && createPortal(<span className="page-lens" data-glass-host="" aria-hidden="true">
                    <GlassLayer surface="liquid" material="tinted" tint={.9} swell={false} pull={false}/>
                </span>,current)}
            </>)
        }
    })
    const stopArticle=enhanceArticle(mount)
    const stopImages=watchImages($('#prism-content'))
    const stopLinks=articleLinks()
    const stopRelated=watchRelatedPosts(mount)
    const stopWaterfall=layoutWaterfall()
    const stopFriends=layoutFooterFriends()
    const stopSubscriptions=watchSubscriptions(mount)
    return ()=>{
        stopNotes?.()
        stopVisits?.()
        stopArticle?.()
        stopLinks?.()
        stopRelated?.()
        stopWaterfall?.()
        stopFriends?.()
        stopSubscriptions?.()
        stopImages()
        roots.forEach(widget=>widget.unmount())
    }
}

function renderPage(mount,source){
    const completeWebsite=enhanceContent(mount)
    const acceptComment=initDiscussion(mount,revealFallback)
    const links = [...source.querySelectorAll('.primary a')].map((a,i)=>{
        const label = a.textContent.trim()
        const img = a.querySelector('img.prism-icon')
        const size = Number(img?.getAttribute('width')) || 24
        const Icon = /首页|home/i.test(label)?House:/归档|存档|archive/i.test(label)?Archive:/订阅|rss/i.test(label)?Rss:/摄影|器材|photo/i.test(label)?Camera:/关于|about/i.test(label)?UserRound:BookOpen
        const active = a.getAttribute('aria-current')==='page' || a.href===location.href
        const artwork = img && <img src={img.src} alt="" width={size} height={size} draggable={false} className="prism-icon"
            style={{'--menu-size':size+'px','--menu-filter':img.style.getPropertyValue('--menu-filter'),'--menu-night':img.style.getPropertyValue('--menu-night')}}/>
        return {
            value:String(i),label,artwork,size,active,motion:img?.dataset.menuMotion,icon:artwork || <Icon strokeWidth={1.8} fill={active?'currentColor':'none'}/>,
            url:a.href,target:a.target||undefined,rel:a.rel||undefined
        }
    })
    const categoryLinks=source.querySelector('#navigation-categories')?.content.querySelectorAll('a') || []
    const categories=[...categoryLinks].filter(a=>!links.some(link=>link.url===a.href)).map(a=>({
        url:a.href,label:categoryLabel(a),active:a.hasAttribute('aria-current')
    }))
    const tabs = links.slice(0,visibleLinks)
    const largest = Math.max(28,...tabs.map(tab=>tab.size))
    $('.site-header').style.setProperty('--bar-base', (largest+34)+'px')
    $('.primary').style.setProperty('--menu-slot', largest+'px')
    // Use the WordPress form's action and query. The footer remains a no-script fallback.
    const fallback=source.querySelector('#lookup')
    const searchAction=fallback.querySelector('form').action
    const query=fallback.querySelector('input[name=s]').value
    fallback.remove()

    class CommentValidationError extends Error {}
    function CommentAction({form,id,name,value,assets}){
        const [dictating,setDictating]=useState(false)
        const [quote,setQuote]=useState(null)
        const [sending,setSending]=useState(false)
        const replying=quote!==null
        const [result,setResult]=useState(null)
        const [error,setError]=useState('')
        // An implicit Enter submission from a text field must not skip confirmation.
        useLayoutEffect(()=>{
            function guard(event){
                event.preventDefault()
                form.querySelector('.comment-slide input[type=range]')?.focus()
            }
            function changeReply(event){
                setQuote(event.detail)
                setSending(false)
                setResult(null)
                setError('')
            }
            form.addEventListener('prism:reply',changeReply)
            form.addEventListener('submit',guard)
            return ()=>{
                form.removeEventListener('prism:reply',changeReply)
                form.removeEventListener('submit',guard)
            }
        },[form])
        async function post(){
            if(dictating)throw new CommentValidationError()
            setError('')
            completeWebsite?.()
            if(replying && !form.elements.comment.value.trim()){
                form.elements.comment.focus()
                setError('请先填写回复内容。')
                throw new CommentValidationError()
            }
            const invalid=form.querySelector('input:invalid,textarea:invalid,select:invalid')
            if(invalid){
                invalid.focus()
                // Let GlassInputError handle its own fields without a second popup.
                if(invalid.closest('.prism-field'))invalid.checkValidity()
                else if(invalid.id==='comment' && invalid.validity.valueMissing){
                    toast.error('请先填写评论内容。')
                }
                else invalid.reportValidity()
                throw new CommentValidationError()
            }
            const started=performance.now()
            const fields=new FormData(form)
            fields.set(name,value)
            const input=form.elements.comment
            if(input)input.readOnly=true
            const receipt=await sendForm(form.action,fields)
            if(!receipt.id)throw new Error('评论未提交，请检查内容后再试。')
            await showSubmitProgress(started)
            if(!form.isConnected)return
            setResult(receipt.status)
            const message=receipt.status==='approved'?'评论已发表':receipt.status==='unapproved'?'评论已提交，等待审核':'评论已提交'
            toast.success(message,{duration:1700})
            window.setTimeout(()=>{
                if(!form.isConnected)return
                input.value=''
                input.readOnly=false
                form.dispatchEvent(new Event('prism:posted'))
                acceptComment(receipt)
            },750)
        }
        function failed(e){
            if(form.elements.comment)form.elements.comment.readOnly=false
            setSending(false)
            if(e instanceof CommentValidationError)return
            const message=e instanceof TypeError?'暂时无法确认提交结果，请检查网络并刷新页面查看。':e.message
            setError(message)
            toast.error('提交评论时遇到问题',{description:message})
        }
        function sendReply(){
            if(sending || dictating || form.elements.comment.readOnly)return
            setSending(true)
            post().catch(failed)
        }
        return <>
            {replying && createPortal(<span className="reply-quote" id="reply-quote">{quote}</span>,form.elements.comment.parentElement)}
            {form.elements.comment && supportsDictation(assets) && createPortal(
                <Dictation input={form.elements.comment} assets={assets} onBusy={setDictating}/>,
                form.elements.comment.parentElement
            )}
            {replying ?
                <GlassButton className="reply-send" material="tinted" tempo="quick" type="button"
                    disabled={dictating || sending} onClick={sendReply} aria-busy={sending && !result}
                    data-save={result?'saved':sending?'saving':'idle'}
                    aria-label={result?'回复已提交':sending?'正在发送回复':'发送回复'}>
                    {result?<Check strokeWidth={3}/>:sending?<LoadingRing/>:<><Send aria-hidden="true"/>发送回复</>}
                </GlassButton> :
                <CommentSubmit resetAfter={900} disabled={dictating} id={id} size="lg"
                    successLabel={result==='approved'?'已发表':result==='unapproved'?'待审核':'已提交'}
                    onConfirm={post} onConfirmError={failed}/>}
            {error && <span className="comment-error">{error}</span>}
        </>
    }
    const comment=$('.comment-action button')
    if(comment && new URL(comment.form.action).origin===location.origin){
        const {form,id,name,value}=comment
        mount(comment.parentElement).render(<CommentAction {...{form,id,name,value}} assets={comment.parentElement.dataset}/>)
    }
    const randomLink = source.querySelector('.random-link').href
    if(source===document)actions.replaceChildren()
    const search={endpoint:fallback.dataset.search,latest:fallback.dataset.latest,action:searchAction,query,
        topics:[...categoryLinks].map(a=>({url:a.href,label:a.textContent.trim()}))}
    const tools = source.querySelector('.footer-tools')
    const feed = tools.querySelector('.feed-address').value
    function renderNav(){
        const night=isNight()
        navRoot.render(<HeaderNavigation key={String(night)} mobileTools={<>
            <button type="button" onClick={toggleNight} aria-pressed={night}>
                {night?<Sun/>:<Moon/>}主题切换
            </button>
            <FeedButton feed={feed} menu/>
        </>}
            {...{links,categories,actions,randomLink,search,narrow}}/>)
    }
    renderNav()

    const socials=[...tools.querySelectorAll('.social-link')].map(link=>({
        name:link.getAttribute('aria-label'),url:link.href,icon:link.firstElementChild
    }))
    footerRoot.render(<FooterTools {...{feed,socials}} onNightChange={night=>{
        renderNav()
        viewRoot?.render(<Views key={String(night)}/>)
    }}/>)
    const switcher=$('.view')
    root.dataset.articleView=$('.home-feed')?.dataset.feed || read('view') || 'list'
    function Views(){
        const [view,set]=useState(root.dataset.articleView)
        return <GlassTabs value={view} onValueChange={v=>{
            if(!v)return
            root.dataset.articleView=v
            save('view',v)
            set(v)
        }} aria-label="文章布局" options={[
            {value:'list',label:'',icon:<List/>,'aria-label':'列表'},
            {value:'cards',label:'',icon:<LayoutGrid/>,'aria-label':'卡片视图'}
        ]}/>
    }
    const viewRoot=switcher ? mount(switcher) : null
    viewRoot?.render(<Views/>)

    for(const link of document.querySelectorAll('.credit-share a[target="_blank"]'))link.onclick=shareArticle
    const copyButton=$('.post-credit .credit-source button')
    if(copyButton){
        copyButton.hidden=false
        copyButton.onclick=copyPage
    }
}

startNavigation(initPage)
root.removeAttribute('data-prism-boot')

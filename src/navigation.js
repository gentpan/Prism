import {slidePage} from './pagination'
import {beginLoading,randomTransition} from './loading'

// Use WordPress's rendered templates for both direct visits and in-site navigation.
const region = '#prism-page'
const minimumLoaderMs = 500
const pageKey = url => url.pathname + url.search
const metadata = 'link[rel="canonical"],link[rel="shortlink"],link[rel="alternate"],link[rel="prev"],link[rel="next"],meta[name="description"],meta[name="robots"],meta[property^="og:"],meta[name^="twitter:"]'
let unmount, mount, active, current = pageKey(location)
const positions = new Map()
let entry = 0, sequence = 0

// Old archive links still select the requested year on the server.
function cleanArchiveUrl(url, root){
    if(!root.querySelector('#archive-calendar'))return
    url.searchParams.delete('archive_year')
    if(url.hash==='#archive-calendar')url.hash=''
}

function eligible(url) {
    return url.origin === location.origin &&
        !/\/(?:wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|feed|trackback|xmlrpc\.php)(?:\/|$)/i.test(url.pathname) &&
        !/\.(?!html?$|php$)[\w]{2,6}$/i.test(url.pathname) &&
        !['feed','preview','rest_route','replytocom','_wpnonce','customize_changeset_uuid','download'].some(k=>url.searchParams.has(k))
}

function remember(){
    positions.set(entry, scrollY)
    if(positions.size>100)positions.delete(positions.keys().next().value)
}

function scrollPage(url, y) {
    let id = url.hash.slice(1)
    try{ id = decodeURIComponent(id) }catch{}
    const target = id && document.getElementById(id)
    if(y == null && target)target.scrollIntoView()
    else scrollTo(0,y ?? 0)
}

function syncHead(doc){
    document.title = doc.title
    document.head.querySelectorAll(metadata).forEach(el=>el.remove())
    document.head.append(...doc.head.querySelectorAll(metadata))
    // WordPress can load extra block styles only on the pages using those blocks.
    for(const style of doc.head.querySelectorAll('link[rel=stylesheet][id],style[id]')){
        const old = document.getElementById(style.id)
        if(!old)document.head.append(style)
        else if(!old.isEqualNode(style))old.replaceWith(style)
    }
    const replies = doc.getElementById('comment-reply-js')
    if(replies && !document.getElementById(replies.id)){
        const script = document.createElement('script')
        script.id = replies.id
        script.src = replies.src
        document.head.append(script)
    }
}

function activationPoint(element){
    const rect=element?.getBoundingClientRect()
    if(!rect?.width || rect.bottom<0 || rect.top>innerHeight)return {x:innerWidth/2,y:innerHeight/2}
    return {x:rect.left+rect.width/2,y:(Math.max(0,rect.top)+Math.min(innerHeight,rect.bottom))/2}
}

export async function navigate(href, back = false, kind = 'page', trigger = document.activeElement){
    const url = new URL(href,location.href)
    if(!eligible(url) || !mount)return location.assign(url.href)
    active?.abort()
    const controller = active = new AbortController()
    const timeout = setTimeout(()=>controller.abort('timeout'),15000)
    const old = document.querySelector(region)
    const finish=beginLoading(old,kind,controller.signal,trigger)
    // The minimum runs in parallel with the request.
    const minimum=new Promise(resolve=>setTimeout(resolve,minimumLoaderMs))
    async function complete(){
        clearTimeout(timeout)
        await minimum
        finish()
        if(active===controller)active=null
    }
    const origin=kind==='random' && activationPoint(trigger)
    let fallback=url
    let leaving=false
    try{
        const slide=kind==='pagination' && slidePage(trigger,controller.signal)
        const response = await fetch(url,{signal:controller.signal,headers:{Accept:'text/html'}})
        const destination = new URL(response.url)
        destination.hash ||= url.hash
        if(!response.ok || !eligible(destination) || !response.headers.get('content-type')?.includes('text/html'))throw Error()
        // Script-dependent articles need a full load. Keep the post already drawn.
        if(kind==='random')fallback=destination
        const doc = new DOMParser().parseFromString(await response.text(),'text/html')
        if(active !== controller)return
        const page = doc.querySelector(region)
        // Let the browser initialize script-dependent embeds and non-theme destinations.
        const content = page?.querySelector('#prism-content')
        // DOMParser treats noscript fallbacks as live elements when imported.
        content?.querySelectorAll('.home-feed .prism-photo > noscript').forEach(node=>node.remove())
        const main = content?.querySelector('#main')
        const native=!main || !page.querySelector('.primary') || !page.querySelector('#lookup form') ||
            !page.querySelector('.feed-address') || !!page.querySelector('script:not([type="application/ld+json"])') ||
            doc.getElementById('prism-js')?.src !== document.getElementById('prism-js')?.src
        if(kind==='random' && main && !back && !destination.hash && doc.body.classList.contains('single-post')){
            // Start a native departure while the button is still showing its ring.
            if(!native)await minimum
            if(active!==controller)return
            await randomTransition(origin,controller.signal,native)
            if(active!==controller)return
            if(!native && document.documentElement.hasAttribute('data-sweep'))page.querySelector('[data-post-entry]')?.setAttribute('data-wave-entry','')
        }
        if(native)throw Error()
        cleanArchiveUrl(destination,main)
        if(slide)await slide
        if(active!==controller)return
        if(!back){
            remember()
            entry=++sequence
            history.pushState({prism:entry},'',destination)
        }else if(destination.href!==location.href){
            history.replaceState(history.state,'',destination)
        }
        current = pageKey(destination)
        if(back || destination.hash)main.removeAttribute('data-post-entry')
        unmount()
        syncHead(doc)
        document.body.className=doc.body.className
        const bar=doc.getElementById('wpadminbar')
        if(bar)document.getElementById('wpadminbar')?.replaceWith(bar)
        // Keep the persistent glass canvases connected, even during history traversal.
        old.querySelector('#prism-content').replaceWith(content)
        const footerInfo = page.querySelector('.foot-info')
        if(footerInfo)old.querySelector('.foot-info')?.replaceWith(footerInfo)
        unmount = mount(page)
        main.tabIndex = -1
        main.focus({preventScroll:true})
        scrollPage(destination, back ? positions.get(entry) : null)
        document.dispatchEvent(new CustomEvent('prism:loaded',{detail:{url:destination.href}}))
    }catch{
        await minimum
        if(active!==controller)return
        if(pageKey(location)===pageKey(url)){
            // A script-dependent page needs a real reload. Carry the saved
            // reading position across it once, just as an in-page Back would.
            const resume=back ? positions.get(entry) : undefined
            history.replaceState({...history.state,prismResume:resume},'',url)
            location.reload()
        }else if(back)location.replace(url.href)
        else{
            location.assign(fallback.href)
            if(kind==='random' && !controller.signal.aborted){
                // Keep the ring in place until the next document takes over.
                leaving=true
                clearTimeout(timeout)
                watchDocumentLoad(controller)
            }
        }
    }finally{
        if(!leaving)await complete()
    }
}

// Native navigation has no fetch finally block. Clear the ring before the
// browser caches this document, and when a navigation is cancelled.
function beginDocumentLoad(url){
    active?.abort()
    const controller=active=new AbortController()
    const {signal}=controller
    beginLoading(document.querySelector(region),'page',signal)
    // A fresh document discards the overlay, so keep the current one until then.
    const launch=setTimeout(()=>{
        if(pageKey(url)===pageKey(location)){
            if(location.hash)history.replaceState(history.state,'',url)
            location.reload()
        }else location.assign(url.href)
    },minimumLoaderMs)
    signal.addEventListener('abort',()=>clearTimeout(launch),{once:true})
    watchDocumentLoad(controller)
}

function watchDocumentLoad(controller){
    const {signal}=controller
    const stop=()=>controller.abort()
    const timeout=setTimeout(stop,15000)
    signal.addEventListener('abort',()=>{
        clearTimeout(timeout)
        if(active===controller)active=null
    },{once:true})
    addEventListener('pagehide',stop,{signal})
    addEventListener('keydown',event=>{if(event.key==='Escape')stop()},{signal})
    window.navigation?.addEventListener('navigateerror',stop,{signal})
}

export function startNavigation(init){
    const initial=new URL(location.href)
    cleanArchiveUrl(initial,document)
    if(initial.href!==location.href){
        history.replaceState(history.state,'',initial)
        current=pageKey(initial)
    }
    unmount = init()
    if(!window.fetch || !window.AbortController || !history.pushState || !document.querySelector(region))return
    mount = init
    history.scrollRestoration='manual'
    const {prismResume,...state}=history.state || {}
    history.replaceState({...state,prism:entry},'')
    if(Number.isFinite(prismResume))scrollPage(location,prismResume)
    document.addEventListener('click',event=>{
        if(event.defaultPrevented || event.button!==0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey)return
        const link = event.target.closest('a[href]')
        if(!link || !link.closest(region) || link.matches('[download],[rel~="external"],[type]:not([type="button"],[type="text/html"]),.comment-author .url,.comment-reply-link,#cancel-comment-reply-link,[data-no-pjax]') ||
            (link.target && link.target!=='_self'))return
        const url = new URL(link.href)
        // The brand always opens a fresh document, even on the home page.
        if(link.matches('.brand') && url.origin===location.origin){
            event.preventDefault()
            beginDocumentLoad(url)
            return
        }
        if(!eligible(url) || pageKey(url)===current)return
        event.preventDefault()
        const random=link.matches('.random-link')
        if(random && link.getAttribute('aria-busy')==='true')return
        const kind=random?'random':link.closest('.prism-pages')?'pagination':'page'
        navigate(url,false,kind,link)
    })
    addEventListener('popstate',event=>{
        remember()
        entry=event.state?.prism ?? entry
        if(current!==pageKey(location))navigate(location.href,true)
        else{
            active?.abort()
            active=null
            scrollPage(location)
        }
    })
}

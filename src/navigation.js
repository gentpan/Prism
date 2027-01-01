import {toast} from './toast'
import {slidePage} from './pagination'
import {beginLoading,randomTransition} from './loading'

// Use WordPress's rendered templates for both direct visits and in-site navigation.
const region = '#prism-page'
const pageKey = url => url.pathname + url.search
const metadata = 'link[rel="canonical"],link[rel="shortlink"],link[rel="alternate"],link[rel="prev"],link[rel="next"],meta[name="description"],meta[name="robots"],meta[property^="og:"],meta[name^="twitter:"]'
let unmount, mount, active, current = pageKey(location)
const positions = new Map()
let entry = 0, sequence = 0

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

function archiveKey(href){
    const url=new URL(href,location.href)
    url.searchParams.delete('archive_year')
    return pageKey(url).replace(/%[a-f0-9]{2}/gi,part=>part.toUpperCase())
}

async function changeArchive(results,url,back,controller){
    const request=new URL(url)
    request.searchParams.set('prism_archive_fragment','1')
    results.querySelector('details').open=false
    results.setAttribute('aria-busy','true')
    const clear=()=>results.removeAttribute('aria-busy')
    controller.signal.addEventListener('abort',clear,{once:true})
    try{
        const response=await fetch(request,{signal:controller.signal,mode:'same-origin'})
        if(!response.ok)throw Error()
        const doc=new DOMParser().parseFromString(await response.text(),'text/html')
        if(active!==controller)return
        const next=doc.querySelector('.archive-results')
        const year=url.searchParams.get('archive_year')
        if(!next || (year && next.dataset.year!==year))throw Error()
        if(!back){
            remember()
            entry=++sequence
            history.pushState({prism:entry},'',url)
        }
        current=pageKey(url)
        results.replaceWith(next)
        if(back)scrollPage(url,positions.get(entry))
        else next.querySelector('summary').focus({preventScroll:true})
    }finally{
        controller.signal.removeEventListener('abort',clear)
        if(active===controller)clear()
    }
}

export async function navigate(href, back = false, kind = 'page', trigger = document.activeElement){
    const url = new URL(href,location.href)
    if(!eligible(url) || !mount)return location.assign(url.href)
    active?.abort()
    const controller = active = new AbortController()
    const timeout = setTimeout(()=>controller.abort('timeout'),15000)
    const old = document.querySelector(region)
    const results=old.querySelector('.prism-archive .archive-results')
    if(results && (back || trigger?.closest('.archive-years')) && archiveKey(current)===archiveKey(url)){
        try{
            await changeArchive(results,url,back,controller)
        }catch{
            if(active!==controller)return
            if(back)location.reload()
            else toast.error('未能加载这一年的归档，请重试。')
        }finally{
            clearTimeout(timeout)
            if(active===controller)active=null
        }
        return
    }
    const origin=kind==='random' && activationPoint(trigger)
    const finish=beginLoading(old,kind,controller.signal)
    // Run the short ring animation alongside the request, even on a warm cache.
    const ring=kind==='random' && !matchMedia('(prefers-reduced-motion: reduce)').matches
        ? new Promise(resolve=>setTimeout(resolve,520)) : null
    try{
        const slide=kind==='pagination' && slidePage(trigger,controller.signal)
        const response = await fetch(url,{signal:controller.signal,headers:{Accept:'text/html'}})
        const destination = new URL(response.url)
        destination.hash ||= url.hash
        if(!response.ok || !eligible(destination) || !response.headers.get('content-type')?.includes('text/html'))throw Error()
        const doc = new DOMParser().parseFromString(await response.text(),'text/html')
        if(active !== controller)return
        const page = doc.querySelector(region)
        // Let the browser initialize script-dependent embeds and non-theme destinations.
        const content = page?.querySelector('#prism-content')
        // DOMParser treats noscript fallbacks as live elements when imported.
        content?.querySelectorAll('.home-feed .prism-photo > noscript').forEach(node=>node.remove())
        const main = content?.querySelector('#main')
        if(!main || !page.querySelector('.primary') || !page.querySelector('#lookup form') ||
            !page.querySelector('.feed-address') || page.querySelector('script:not([type="application/ld+json"])') ||
            doc.getElementById('prism-js')?.src !== document.getElementById('prism-js')?.src)throw Error()
        if(kind==='random' && !back && !destination.hash && doc.body.classList.contains('single-post')){
            if(ring)await ring
            if(active!==controller)return
            await randomTransition(origin,controller.signal)
            if(active!==controller)return
            if(document.documentElement.hasAttribute('data-sweep'))page.querySelector('[data-post-entry]')?.setAttribute('data-wave-entry','')
        }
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
        if(active!==controller)return
        if(pageKey(location)===pageKey(url)){
            history.replaceState(history.state,'',url)
            location.reload()
        }else if(back)location.replace(url.href)
        else location.assign(url.href)
    }finally{
        clearTimeout(timeout)
        finish()
        if(active===controller)active=null
    }
}

export function startNavigation(init){
    unmount = init()
    if(!window.fetch || !window.AbortController || !history.pushState || !document.querySelector(region))return
    mount = init
    history.scrollRestoration='manual'
    history.replaceState({...history.state,prism:entry},'')
    document.addEventListener('keydown',event=>{
        if(event.key!=='Escape')return
        const menu=document.querySelector('.archive-years[open]')
        if(menu){
            menu.open=false
            menu.querySelector('summary').focus({preventScroll:true})
        }
    })
    document.addEventListener('click',event=>{
        const menu=document.querySelector('.archive-years[open]')
        if(menu && !menu.contains(event.target))menu.open=false
        if(event.defaultPrevented || event.button!==0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey)return
        const link = event.target.closest('a[href]')
        if(!link || !link.closest(region) || link.matches('[download],[rel~="external"],[type]:not([type="button"],[type="text/html"]),.comment-author .url,.comment-reply-link,#cancel-comment-reply-link,[data-no-pjax]') ||
            (link.target && link.target!=='_self'))return
        if(link.matches('.archive-years a[aria-current]')){
            event.preventDefault()
            link.closest('details').open=false
            link.closest('details').querySelector('summary').focus({preventScroll:true})
            return
        }
        const url = new URL(link.href)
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

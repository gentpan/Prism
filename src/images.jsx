import {roundGlass} from './optics'
import {createRoot} from 'react-dom/client'
import {flushSync} from 'react-dom'
import {useState} from 'react'
import {ChevronLeft,ChevronRight,X} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {GlassButton} from './glass/glass-button'
import {LoadingRing} from './loading'

const reduced=matchMedia('(prefers-reduced-motion: reduce)')
const zoomLink='a.prism-photo:not([data-no-zoom])'

function PhotoLoading(){
    return <span className="photo-loading prism-ui" aria-hidden="true">
        <span data-glass-host="">
            <GlassLayer {...roundGlass} blur={9} swell={false} pull={false}/>
            <LoadingRing/>
        </span>
    </span>
}

function EnlargedPhoto({link,direction}){
    const [status,setStatus]=useState('pending')
    const caption=link.dataset.photoCaption
    function show(event){
        setStatus('ready')
        if(reduced.matches)return
        const photo=event.currentTarget.parentElement
        if(direction){
            photo.animate([{transform:`translateX(${direction*48}px)`,opacity:.5},{transform:'none',opacity:1}],
                {duration:200,easing:'ease-out'})
            return
        }
        const from=link.getBoundingClientRect(),to=photo.getBoundingClientRect()
        if(!to.width || !to.height)return
        const x=from.left+from.width/2-to.left-to.width/2
        const y=from.top+from.height/2-to.top-to.height/2
        const scale=Math.min(1,from.width/to.width,from.height/to.height)
        photo.animate([{transform:`translate(${x}px,${y}px) scale(${scale})`,opacity:.45},{transform:'none',opacity:1}],
            {duration:340,easing:'cubic-bezier(.2,.8,.2,1)'})
    }
    return <>
        {status==='pending' && <PhotoLoading/>}
        {status==='error'?<p role="alert">原图加载失败</p>:
            <span className="photo-frame">
                <img src={link.href} alt={link.querySelector('img').alt} draggable={false} onLoad={show} onError={()=>setStatus('error')}/>
                {status==='ready' && caption && <span className="photo-caption">{caption}</span>}
            </span>}
    </>
}

function swipePhotos(dialog,move){
    let start
    function reset(){
        start=null
        dialog.style.removeProperty('--swipe-x')
    }
    dialog.addEventListener('touchstart',event=>{
        reset()
        if(event.touches.length!==1 || event.target.closest('button') || window.visualViewport?.scale>1)return
        start=event.touches[0]
    },{passive:true})
    dialog.addEventListener('touchmove',event=>{
        if(!start || reduced.matches)return
        const dx=event.touches[0].clientX-start.clientX
        if(Math.abs(dx)>Math.abs(event.touches[0].clientY-start.clientY)){
            dialog.style.setProperty('--swipe-x',Math.max(-96,Math.min(96,dx*.55))+'px')
        }
    },{passive:true})
    dialog.addEventListener('touchcancel',reset)
    dialog.addEventListener('touchend',event=>{
        if(!start)return
        const dx=event.changedTouches[0].clientX-start.clientX
        const dy=event.changedTouches[0].clientY-start.clientY
        reset()
        // Don't let a drag synthesize a tap that closes the newly displayed photo.
        if(event.cancelable && Math.hypot(dx,dy)>10)event.preventDefault()
        if(Math.abs(dx)>=40 && Math.abs(dx)>Math.abs(dy)*1.3)move(dx<0?1:-1)
    },{passive:false})
}

function openViewer(link){
    const group=link.closest('.note-entry,.single-post .article-body > .prose')
    const photos=group?[...group.querySelectorAll(zoomLink)].filter(a=>a.querySelector('img')):[link]
    let index=photos.indexOf(link)
    const multiple=photos.length>1
    const dialog=document.createElement('dialog')
    dialog.className='photo-viewer prism-ui'
    dialog.setAttribute('autofocus','')
    dialog.setAttribute('aria-label',multiple?'浏览大图':link.getAttribute('aria-label') || '查看大图')
    document.body.append(dialog)
    const root=createRoot(dialog)
    const close=()=>dialog.close()
    function move(direction){
        index=(index+direction+photos.length)%photos.length
        render(direction)
    }
    function render(direction){
        root.render(<>
            <EnlargedPhoto key={index} link={photos[index]} direction={direction}/>
            <GlassButton className="tool photo-close" aria-label="关闭大图" onClick={close} optics={roundGlass.optics} tint={.97}><X/></GlassButton>
            {multiple && <>
                <GlassButton className="tool photo-prev" aria-label="上一张" onClick={()=>move(-1)} optics={roundGlass.optics} tint={.97} pull={false}><ChevronLeft/></GlassButton>
                <span className="photo-count" role="status" aria-atomic="true">{index+1} / {photos.length}</span>
                <GlassButton className="tool photo-next" aria-label="下一张" onClick={()=>move(1)} optics={roundGlass.optics} tint={.97} pull={false}><ChevronRight/></GlassButton>
            </>}
        </>)
    }
    if(multiple){
        swipePhotos(dialog,move)
        dialog.addEventListener('keydown',event=>{
            if(event.altKey || event.ctrlKey || event.metaKey || !['ArrowLeft','ArrowRight'].includes(event.key))return
            event.preventDefault()
            move(event.key==='ArrowLeft'?-1:1)
        })
    }
    dialog.addEventListener('close',()=>{
        root.unmount()
        dialog.remove()
        if(link.isConnected)link.focus({preventScroll:true})
    },{once:true})
    dialog.addEventListener('click',event=>{
        if(!event.target.closest('button'))close()
    })
    flushSync(()=>render(0))
    dialog.showModal()
    return close
}

// Keep the original caption for screen readers. Only overlay a single photo's plain label.
function attachCaption(img,link){
    if(!link.closest('.single-post .article-body > .prose') || link.dataset.photoCaption)return
    const figure=img.closest('figure,.wp-caption')
    const caption=figure?.querySelector(':scope > figcaption,:scope > .wp-caption-text')
    const legacy=img.closest('[data-title]')
    if(caption && (figure.querySelectorAll('img').length!==1 || caption.querySelector('a,button,input,video')))return
    const title=legacy===img || legacy?.querySelectorAll('img').length===1 ? legacy.dataset.title : ''
    const text=caption?.textContent.trim() || title?.trim() || img.title.trim()
    if(!text)return
    const label=document.createElement('span')
    label.className='photo-caption'
    label.textContent=text
    if(caption){
        caption.classList.add('screen-reader-text')
        label.setAttribute('aria-hidden','true')
    }
    link.dataset.photoCaption=text
    link.append(label)
}

// Preserve author links, native block lightboxes and non-photographic inline icons.
function contentLink(img){
    if(img.matches('.emoji,.wp-smiley,.prism-icon,.avatar,.wp-block-latest-comments__comment-avatar') || img.closest('button,.wp-block-avatar,.wp-lightbox-container,[data-no-zoom]'))return
    let link=img.closest('a')
    if(link){
        if(link.hasAttribute('download') || link.target || !/^https?:$/.test(link.protocol) ||
            !/\.(avif|webp|png|jpe?g|gif)$/i.test(link.pathname))return
    }else{
        const url=img.dataset.prismFull || img.src || img.currentSrc
        if(!url)return
        const node=img.closest('picture') || img
        link=document.createElement('a')
        link.href=url
        if(!/^https?:$/.test(link.protocol))return
        link.setAttribute('aria-label',img.alt?'放大图片 · '+img.alt:'放大图片')
        node.replaceWith(link)
        link.append(node)
    }
    link.classList.add('prism-photo')
    link.dataset.noPjax=''
    return link
}

export function watchImages(page){
    const events=new AbortController()
    const pending=new Map()
    // Keep a long caption readable even on a narrow gallery thumbnail.
    const captions=new ResizeObserver(entries=>{
        const links=new Set(entries.map(({target})=>target.closest('[data-photo-caption]')))
        requestAnimationFrame(()=>{
            if(events.signal.aborted)return
            for(const link of links){
                if(!link?.isConnected)continue
                const img=link.querySelector('img'),label=link.querySelector('.photo-caption')
                if(img && label)link.classList.toggle('caption-below',label.offsetHeight>img.offsetHeight)
            }
        })
    })
    let closeViewer
    const observer=window.IntersectionObserver && new IntersectionObserver(entries=>{
        for(const entry of entries){
            const item=pending.get(entry.target)
            if(!item)continue
            if(entry.isIntersecting)item.reveal()
            else item.hide()
        }
    },{rootMargin:'100px'})

    function watch(img,host){
        const cover=host.matches('.home-feed :is(.entry-photo,.stream-photo)')
        let timer,slot,overlay
        let nearby=!observer
        function reveal(){
            if(cover){
                nearby=true
                if(img.dataset.coverSrc){
                    if(img.dataset.coverSrcset)img.srcset=img.dataset.coverSrcset
                    img.src=img.dataset.coverSrc
                    delete img.dataset.coverSrcset
                    delete img.dataset.coverSrc
                }
                if(img.complete && (img.naturalWidth || img.currentSrc))return settle()
            }
            // Show the skeleton immediately, but skip the spinner on fast loads.
            if(slot || timer)return
            timer=setTimeout(()=>{
                if(!cover && img.complete && (img.naturalWidth || img.currentSrc))return settle()
                slot=document.createElement('span')
                slot.style.display='contents'
                host.append(slot)
                overlay=createRoot(slot)
                overlay.render(<PhotoLoading/>)
            },150)
        }
        function hide(){
            nearby=false
            clearTimeout(timer)
            timer=null
            overlay?.unmount()
            slot?.remove()
            slot=overlay=null
        }
        async function settle(){
            // Native lazy loading can finish well before a cover enters the viewport.
            if(cover && pending.has(img)){
                if(!nearby)return
                if(img.naturalWidth && img.decode)await img.decode().catch(()=>{})
                if(!nearby || !img.complete || events.signal.aborted)return
            }
            observer?.unobserve(img)
            pending.delete(img)
            hide()
            host.classList.remove('is-pending')
            host.classList.toggle('is-broken',!img.naturalWidth)
        }
        // WebKit can report complete before choosing a lazy srcset candidate.
        // Keep listening for subsequent source changes, including error recovery.
        for(const type of ['load','error'])img.addEventListener(type,settle,{signal:events.signal})
        if(!cover && img.complete && img.naturalWidth)return
        host.classList.add('is-pending')
        pending.set(img,{reveal,hide})
        if(observer)observer.observe(img)
        else reveal()
    }
    function scan(container){
        for(const img of container.querySelectorAll('.prism-photo img,.prose img,.sea,.category-panels a>img,.showcase-body .wp-block-media-text__media img')){
            const host=img.closest('.prism-photo,.mast,.category-panels a') || contentLink(img)
            if(!host)continue
            if(host.matches(zoomLink)){
                host.setAttribute('aria-haspopup','dialog')
                attachCaption(img,host)
                const label=host.querySelector('.photo-caption')
                if(label){
                    captions.observe(img)
                    captions.observe(label)
                }
            }
            watch(img,host)
        }
    }
    scan(page)
    page.addEventListener('prism:notes-added',event=>event.detail.forEach(scan),{signal:events.signal})
    page.addEventListener('click',event=>{
        const link=event.target.closest(zoomLink)
        if(!link || event.defaultPrevented || event.button!==0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey)return
        event.preventDefault()
        closeViewer=openViewer(link)
    },{signal:events.signal})
    return ()=>{
        events.abort()
        captions.disconnect()
        observer?.disconnect()
        for(const item of pending.values())item.hide()
        closeViewer?.()
    }
}

import {ChevronDown} from 'lucide-react'
import {GlassButton} from './glass/glass-button'
import {createRoot} from 'react-dom/client'
import {flushSync} from 'react-dom'
import {GlassLayer} from './glass/glass-layer'
import {sweepPage} from './glass/glass-sweep'

const prismBlue = getComputedStyle(document.documentElement).getPropertyValue('--blue-fill').trim() || '#0057d7'
const reduced=matchMedia('(prefers-reduced-motion: reduce)')

export async function showSubmitProgress(started){
    const remaining=650-(performance.now()-started)
    if(remaining>0 && !reduced.matches){
        await new Promise(resolve=>setTimeout(resolve,remaining))
    }
}

export function LoadingRing({begin="0s"}){
    const timing={
        begin,dur:'1.5s',calcMode:'spline',repeatCount:'indefinite',
        keyTimes:'0;0.475;0.95;1',
        keySplines:'0.42 0 0.58 1;0.42 0 0.58 1;0.42 0 0.58 1'
    }
    return <svg className="loading-ring" aria-hidden="true" viewBox="0 0 24 24" stroke="currentColor">
        <g>
            <circle cx="12" cy="12" r="9.5" fill="none" strokeWidth="3" strokeLinecap="round" strokeDasharray="42 150">
                {!reduced.matches && <>
                    <animate {...timing} attributeName="stroke-dasharray" values="0 150;42 150;42 150;42 150"/>
                    <animate {...timing} attributeName="stroke-dashoffset" values="0;-16;-59;-59"/>
                </>}
            </circle>
            {!reduced.matches && <animateTransform attributeName="transform" type="rotate" dur="2s"
                values="0 12 12;360 12 12" repeatCount="indefinite"/>}
        </g>
    </svg>
}

// Random visits use the existing header button, never the page-wide loader.
export function beginLoading(page,kind,signal,trigger){
    if(kind==='random'){
        const button=trigger
        button.setAttribute('aria-busy','true')
        const ring=createRoot(button.querySelector('.random-loader'))
        flushSync(()=>ring.render(<LoadingRing begin="-0.45s"/>))
        let finished=false
        function finish(){
            if(finished)return
            finished=true
            signal.removeEventListener('abort',finish)
            button.removeAttribute('aria-busy')
            ring.unmount()
        }
        signal.addEventListener('abort',finish,{once:true})
        return finish
    }
    const label=kind==='category'?'正在加载分类':'正在加载页面'
    const loader=document.createElement('div')
    loader.className='prism-loader prism-ui'
    loader.setAttribute('role','status')
    page.setAttribute('aria-busy','true')
    document.body.append(loader)
    const root=createRoot(loader)
    // Commit a visible arc in the click handler, even before a native reload.
    flushSync(()=>root.render(<span data-glass-host="">
        <GlassLayer tint={.84} blur={12} swell={false} pull={false} optics={{inner:.4,shadow:.85}}/>
        <LoadingRing begin="-0.45s"/>
        <span className="screen-reader-text">{label}</span>
    </span>))
    let finished=false
    function finish(){
        if(finished)return
        finished=true
        signal.removeEventListener('abort',finish)
        page.removeAttribute('aria-busy')
        root.unmount()
        loader.remove()
    }
    signal.addEventListener('abort',finish,{once:true})
    return finish
}

// A document load discards the current canvas. Let the wave cross first.
export function randomTransition(at,signal,native=false){
    if(reduced.matches || document.hidden || signal.aborted)return
    return new Promise(resolve=>{
        const guard=setTimeout(done,900)
        let crossing, wave
        function done(){
            clearTimeout(guard)
            clearTimeout(crossing)
            wave?.remove()
            signal.removeEventListener('abort',done)
            resolve()
        }
        function change(){
            if(native && document.documentElement.hasAttribute('data-sweep')){
                crossing=setTimeout(done,420)
            }else done()
        }
        signal.addEventListener('abort',done,{once:true})
        try{
            const started=document.startViewTransition && sweepPage({
                at,from:'center',work:Promise.resolve(),change,
                colors:['#101011',prismBlue,prismBlue,'#ffffff'],
                tune:{gather:40,snap:55,release:240,run:540,hold:.15,strike:.4,
                    wave:{anticipation:.05,travel:native ? .46 : .95,linger:.16,rimFade:.35,hairlineLinger:.2,
                        hairlineFade:.16,particleLife:.52,particleCount:14,strength:.42}}
            })
            if(started)return
            // Browsers without View Transitions or a glass engine.
            const radius=Math.hypot(Math.max(at.x,innerWidth-at.x),Math.max(at.y,innerHeight-at.y))
            wave=document.createElement('div')
            wave.style.cssText=`position:fixed;pointer-events:none;z-index:2147483000;inset:0;
                background:radial-gradient(circle ${radius}px at ${at.x}px ${at.y}px,transparent 74%,${prismBlue} 92%,transparent 100%);
                transform-origin:${at.x}px ${at.y}px`
            document.body.append(wave)
            wave.animate({transform:['scale(.02)','scale(1.2)'],opacity:[.85,.6,0]},
                {duration:460,easing:'ease-out'}).finished.then(done,done)
        }catch{done()}
    })
}


// Keep the server link usable without JS and share one interaction across both streams.
export function mountPager(mount,pager,signal,kind,append){
    let href=pager.querySelector('a')?.href
    let busy=false, message=''
    const root=mount(pager)
    pager.classList.add('prism-ui')
    function render(label='点击加载'){
        root.render(<>
            {href && <GlassButton asChild surface="liquid" material="tinted" tint={.88} tempo="quick"
                className="rounded-none" onClick={load} aria-busy={busy||undefined} aria-label={busy?'加载中':label}>
                <a href={href} data-no-pjax=""><span className="more-label">{label}<ChevronDown size={16}/></span></a>
            </GlassButton>}
            <span role="status" className="screen-reader-text">{message}</span>
        </>)
    }
    async function load(event){
        if(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)return
        event.preventDefault()
        if(busy)return
        busy=true
        message=''
        render()
        const url=new URL(href)
        url.searchParams.set('prism_'+kind+'_fragment','1')
        const wait=new Promise(resolve=>setTimeout(resolve,1000))
        try{
            const response=await fetch(url,{signal,cache:'no-store',mode:'same-origin',redirect:'error'})
            if(!response.ok)throw Error()
            const doc=new DOMParser().parseFromString(await response.text(),'text/html')
            const next=doc.querySelector('.note-pager a')?.href
            if(next===href)throw Error()
            await wait
            if(signal.aborted || !pager.isConnected)return
            const cards=append(doc)
            href=next
            if(event.detail===0 && cards.length){
                const target=cards[0].querySelector('h2 a') || cards[0]
                if(target===cards[0])target.tabIndex=-1
                target.focus({preventScroll:true})
            }
            message='已加载 '+cards.length+(kind==='note'?' 条说说':' 篇文章')+(next?'':'，已全部加载')
            busy=false
            render()
        }catch{
            await wait
            if(signal.aborted || !pager.isConnected)return
            busy=false
            message='加载失败'
            render('点击重试')
        }
    }
    render()
    return next=>{
        if(!busy && next!==href){href=next;render()}
    }
}

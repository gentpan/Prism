import {createRoot} from 'react-dom/client'
import {GlassLayer} from './glass/glass-layer'
import {prismBlue} from './glass/controls/glass/tokens'
import {sweepPage} from './glass/glass-sweep'

const delay=200
const reduced=matchMedia('(prefers-reduced-motion: reduce)')

export async function showSubmitProgress(started){
    const remaining=650-(performance.now()-started)
    if(remaining>0 && !reduced.matches){
        await new Promise(resolve=>setTimeout(resolve,remaining))
    }
}

export function LoadingRing(){
    const timing={
        dur:'1.5s',calcMode:'spline',repeatCount:'indefinite',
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
export function beginLoading(page,kind,signal){
    if(kind==='random'){
        const button=page.querySelector('.random-link')
        button.setAttribute('aria-busy','true')
        const ring=createRoot(button.querySelector('.random-loader'))
        ring.render(<LoadingRing/>)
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
    let loader,root,finished=false
    page.setAttribute('aria-busy','true')
    const reveal=setTimeout(()=>{
        const label=kind==='category'?'正在加载分类':'正在加载页面'
        loader=document.createElement('div')
        loader.className='prism-loader prism-ui'
        loader.setAttribute('role','status')
        document.body.append(loader)
        root=createRoot(loader)
        root.render(<span data-glass-host="">
            <GlassLayer tint={.84} blur={12} swell={false} pull={false} optics={{inner:.4,shadow:.85}}/>
            <LoadingRing/>
            <span className="screen-reader-text">{label}</span>
        </span>)
    },kind==='pagination'?550:delay)
    function finish(){
        if(finished)return
        finished=true
        clearTimeout(reveal)
        signal.removeEventListener('abort',finish)
        page.removeAttribute('aria-busy')
        root?.unmount()
        loader?.remove()
    }
    signal.addEventListener('abort',finish,{once:true})
    return finish
}

// Called only after a valid destination has arrived. The kit invokes change inside
// the view transition. A skipped transition must never block the actual navigation.
export function randomTransition(at,signal){
    if(reduced.matches || document.hidden || !document.startViewTransition)return
    return new Promise(resolve=>{
        const guard=setTimeout(done,900)
        function done(){
            clearTimeout(guard)
            signal.removeEventListener('abort',done)
            resolve()
        }
        signal.addEventListener('abort',done,{once:true})
        try{
            const started=sweepPage({
                at,from:'center',work:Promise.resolve(),change:done,
                colors:['#101011',prismBlue,prismBlue,'#ffffff'],
                tune:{gather:40,snap:55,release:240,run:540,hold:.15,strike:.4,
                    wave:{anticipation:.05,travel:.95,linger:.16,rimFade:.35,hairlineLinger:.2,
                        hairlineFade:.16,particleLife:.52,particleCount:14,strength:.42}}
            })
            if(!started)done()
        }catch{done()}
    })
}

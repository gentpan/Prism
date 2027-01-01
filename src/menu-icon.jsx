import {useId,useLayoutEffect,useRef} from 'react'

const animated=new Set(['home','about','chat','links','friends','archive','rss'])

export function menuTab(link){
    return animated.has(link.motion)
        ? {...link,icon:<MenuIcon name={link.motion} size={link.size} selected={link.active}/>}
        : link
}

// The glass lens paints a snapshot while traveling. Play the glyph once it clears.
function useConfirmation(ref,name){
    useLayoutEffect(()=>{
        const svg=ref.current
        const tab=svg.closest('a,button')
        const bar=tab.closest('[data-glass-nav]')
        let frame,timer
        function reset(){
            cancelAnimationFrame(frame)
            clearTimeout(timer)
            svg.removeAttribute('data-confirm')
        }
        function confirm(event){
            if(event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
                matchMedia('(prefers-reduced-motion: reduce)').matches)return
            reset()
            const start=performance.now()
            function play(){
                if(bar.hasAttribute('data-glass-moving') && performance.now()-start<450){
                    frame=requestAnimationFrame(play)
                    return
                }
                svg.setAttribute('data-confirm','')
                timer=setTimeout(reset,720)
            }
            frame=requestAnimationFrame(()=>{frame=requestAnimationFrame(play)})
        }
        tab.addEventListener('click',confirm)
        return ()=>{tab.removeEventListener('click',confirm);reset()}
    },[name])
}

function Cutout({id,children}){
    return <defs><mask id={id} maskUnits="userSpaceOnUse" x="-5" y="-5" width="34" height="34" stroke="none">
        <rect x="-5" y="-5" width="34" height="34" fill="white"/>
        {children}
    </mask></defs>
}

function Dots({more=false,color='currentColor'}){
    return <g fill={color} stroke="none" className="pm-dots">
        {(more?[5,12,19]:[6.9,12,17.1]).map(x=><circle key={x} cx={x} cy="12" r={more?1.7:1.31}/>)}
    </g>
}

function glyph(name,id,selected){
    const mask=selected?'url(#'+id+')':undefined
    const ink={fill:'currentColor',fillOpacity:selected?1:0,strokeWidth:selected?1.95:1.55}
    switch(name){
    case 'home':return <g className="pm-building">
        <Cutout id={id}><path className="pm-opening" d="M9.8 23v-5.4a2.2 2.2 0 0 1 4.4 0V23Z" fill="black"/></Cutout>
        <path {...ink} mask={mask} d="M9.964 3.786C10.804 2.946 11.337 2.413 12 2.413C12.663 2.413 13.196 2.946 14.036 3.786L20.129 9.879C20.806 10.556 21.262 11.012 21.058 11.506C20.853 12 20.209 12 19.25 12V16.3C19.25 18.343 19.25 19.639 18.445 20.445C17.639 21.25 16.343 21.25 14.3 21.25H9.7C7.657 21.25 6.361 21.25 5.555 20.445C4.75 19.639 4.75 18.343 4.75 16.3V12C3.791 12 3.147 12 2.942 11.506C2.738 11.012 3.194 10.556 3.871 9.879Z"/>
        <path className="pm-doorline" opacity={selected?0:1} d="M9.75 21.25V17.75A2.25 2.25 0 0 1 14.25 17.75V21.25"/>
        <path className="pm-rays" opacity="0" strokeWidth="1.25" d="M4.5 5.25 2.65 3.4M19.5 5.25 21.35 3.4"/>
    </g>
    case 'about':return <>
        <circle {...ink} className="pm-head" cx="12" cy="7.1" r="4.65"/>
        <path {...ink} className="pm-shoulders" d="M3.75 19.674C3.75 16.955 5.955 14.75 8.674 14.75H15.326C18.045 14.75 20.25 16.955 20.25 19.674C20.25 20.545 19.545 21.25 18.674 21.25H5.326C4.455 21.25 3.75 20.545 3.75 19.674Z"/>
        <path className="pm-star" opacity="0" stroke="none" fill="currentColor" d="M20 1.1Q20.5 4.9 23.9 5.4Q20.5 5.9 20 9.7Q19.5 5.9 16.1 5.4Q19.5 4.9 20 1.1Z"/>
    </>
    case 'chat':return <g className="pm-chat">
        <Cutout id={id}><Dots color="black"/></Cutout>
        <path {...ink} mask={mask} d="M1.75 12A10.25 10.25 0 1 1 12 22.25H1.75Z"/>
        <g opacity={selected?0:1}><Dots/></g>
    </g>
    case 'friends':return <g {...ink}>
        <circle className="pm-friend" cx="7.5" cy="8" r="3.7"/>
        <circle className="pm-friend" cx="17.8" cy="7" r="3.15"/>
        <path d="M1.5 19A4.4 4.4 0 0 1 5.9 14.6H9.1A4.4 4.4 0 0 1 13.5 19Q13.5 20.5 12 20.5H3Q1.5 20.5 1.5 19Z"/>
        <path d="M15.9 14Q16.65 13.5 18 13.5A4.4 4.4 0 0 1 22.4 17.9V18.5Q22.4 20 20.9 20H16.8" />
    </g>
    case 'links':return <g strokeWidth={selected?2.5:1.55}>
        <path className="pm-left" d="M10 6H8A6 6 0 0 0 8 18H10"/>
        <path className="pm-right" d="M14 6H16A6 6 0 0 1 16 18H14"/>
        <path className="pm-join" d="M7.5 12H16.5"/>
    </g>
    case 'archive':return <>
        <Cutout id={id}><path stroke="black" strokeWidth="2" d="M9.5 12H14.5"/></Cutout>
        <g className="pm-box">
            <path {...ink} mask={mask} d="M3.75 6.65V18A3.25 3.25 0 0 0 7 21.25H17A3.25 3.25 0 0 0 20.25 18V6.65Z"/>
            <path opacity={selected?0:1} d="M9.5 12H14.5"/>
        </g>
        <path {...ink} className="pm-lid" d="M2.75 4.7Q2.75 2.75 4.7 2.75H19.3Q21.25 2.75 21.25 4.7T19.3 6.65H4.7Q2.75 6.65 2.75 4.7Z"/>
    </>
    case 'rss':return <g strokeWidth={selected?2.5:1.55}>
        <circle className="pm-source" fill="currentColor" stroke="none" cx="3.8" cy="19.5" r={selected?2.2:1.5}/>
        <path className="pm-wave" d="M3 10.35A10 10 0 0 1 13 20.35"/>
        <path className="pm-wave" d="M3 2A18.25 18.25 0 0 1 21.25 20.25"/>
    </g>
    case 'more':return <>
        <g className="pm-more" opacity={selected?0:1}><Dots more/></g>
        <path className="pm-close" opacity={selected?1:0} strokeWidth="2" d="M6 6 18 18M6 18 18 6"/>
    </>
    }
}

export function MenuIcon({name,size=23,selected}){
    const ref=useRef(null)
    const id='prism-menu-'+useId().replace(/[^a-z0-9]/gi,'')
    useConfirmation(ref,name)
    return <svg ref={ref} aria-hidden="true" className="menu-motion" data-glass-glyph={selected?name+"-on":name} style={{'--menu-size':size+'px'}}
        viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.55" fill="none" strokeLinecap="round" strokeLinejoin="round">
        {glyph(name,id,selected)}
    </svg>
}

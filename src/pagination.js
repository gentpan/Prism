import {createTabBarMotion} from './glass/glass-tab-bar-motion'

// The live page number stays a WordPress link/label. Only its glass moves.
export function slidePage(link,signal){
    const track=link.closest('.page-track')
    const lens=track?.querySelector('.page-lens')
    if(!lens || document.hidden || !lens.animate || matchMedia('(prefers-reduced-motion: reduce)').matches)return

    const numbers=[...track.querySelectorAll('.page-numbers:not(.prev,.next)')].filter(n=>n.offsetWidth)
    const current=numbers.find(n=>n.matches('.current'))
    const target=link.matches('.prev,.next') ? numbers.find(n=>n.href===link.href) : link
    if(!target || !current || target.offsetTop!==current.offsetTop)return

    const slots=numbers.map(n=>({x:n.offsetLeft+n.offsetWidth/2,w:n.offsetWidth}))
    const start=slots[numbers.indexOf(current)]
    const end=slots[numbers.indexOf(target)]
    if(!end)return
    const motion=createTabBarMotion({w:track.offsetWidth,h:track.offsetHeight,slots},numbers.indexOf(current))
    motion.press({x:end.x,y:track.offsetHeight/2})
    motion.release(true)

    // Sample the header spring once so motion runs independently of HTML parsing.
    const frames=[]
    const colors=numbers.map(()=>[])
    const ink=getComputedStyle(track).color
    for(let i=0;i<=24;i++){
        const {lens:{x,w,sy,grow}}=motion.step(i ? 1/60 : 0)
        // Keep the lifted lens inside the small track and land exactly on the new number.
        const width=i===24?end.w:w-grow*.55
        const center=i===24?end.x:x
        const height=i===24?1:sy+grow/140
        frames.push({transform:`translateX(${center-start.x}px) scale(${width/start.w},${height})`})
        slots.forEach((slot,j)=>colors[j].push(Math.abs(center-slot.x)<width/2-5 ? '#fff' : ink))
    }
    const options={duration:400,fill:'forwards'}
    const slide=lens.animate(frames,options)
    const labels=numbers.map((n,i)=>n.animate({color:colors[i]},options))
    signal.addEventListener('abort',()=>{
        slide.cancel()
        labels.forEach(a=>a.cancel())
    },{once:true})
    return slide.finished.catch(()=>{})
}

import {useEffect,useRef,useState} from 'react'
import {createPortal} from 'react-dom'
import {Gauge,RefreshCw} from 'lucide-react'

const number=n=>n.toLocaleString('zh-CN')
const tick=n=>n>=100000000?number(n/100000000)+'亿':n>=10000?number(n/10000)+'万':number(n)
const sum=values=>values.reduce((a,b)=>a+b,0)
function scale(max){
    const base=10**Math.floor(Math.log10(Math.max(1,max/4)))
    return 4*base*[1,2,3,4,5,6,8,10].find(n=>n*base*4>=max)
}

function Plot({points,traffic=false}){
    const [cursor,setCursor]=useState(null)
    const last=points.length-1
    const step=100/points.length
    const x=i=>(i+.5)*step
    const peak=scale(Math.max(...points.map(p=>sum(p.values))))
    const y=n=>100-100*n/peak
    const label=i=>points[i].title+' · '+points[i].detail
    const active=cursor??last
    const marks=points.map((p,i)=>p.values[0]===null?'':(i&&points[i-1].values[0]!==null?'L':'M')+x(i)+','+y(p.values[0]))
    function move(e){
        const box=e.currentTarget.getBoundingClientRect()
        setCursor(Math.min(last,Math.max(0,Math.floor((e.clientX-box.left)/box.width*points.length))))
    }
    function key(e){
        const target={Home:0,End:last,ArrowLeft:active-1,ArrowRight:active+1,ArrowUp:active+1,ArrowDown:active-1}[e.key]
        if(target===undefined)return
        e.preventDefault()
        setCursor(Math.min(last,Math.max(0,target)))
    }
    return <div className="stats-chart" data-long={points.length>14}>
        {[0,1,2,3,4].map(n=><div key={n} className="stats-rule" style={{bottom:n*25+'%'}} aria-hidden="true"><span>{tick(n*peak/4)}</span></div>)}
        <div className="stats-plot" role="slider" tabIndex={0} aria-label={traffic?'浏览趋势，使用方向键查看':'发布趋势，使用方向键查看'}
            aria-valuemin={0} aria-valuemax={last} aria-valuenow={active} aria-valuetext={label(active)}
            onKeyDown={key} onFocus={()=>setCursor(i=>i??last)} onBlur={()=>setCursor(null)}
            onPointerDown={move} onPointerMove={move} onPointerLeave={e=>{if(e.pointerType==='mouse')setCursor(null)}}>
            {traffic && <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <path d={marks.join(' ')} fill="none" stroke="currentColor" strokeWidth="2.5" vectorEffect="non-scaling-stroke" strokeLinejoin="round"/>
            </svg>}
            {points.map(({values,short},i)=><div key={i} className="stats-tick" aria-hidden="true" data-active={cursor===i}>
                {traffic ? values[0]!==null && <i style={{bottom:100-y(values[0])+'%'}}/> :
                    <div className="stats-bar">{values.map((v,j)=><i key={j} style={{height:100-y(v)+'%'}}/>)}</div>}
                {(i%Math.ceil(points.length/12)===0) &&
                    <span data-minor={i%(2*Math.ceil(points.length/12))!==0}>{short}</span>}
            </div>)}
            {cursor!==null && <output aria-hidden="true" style={{left:x(cursor)+'%',translate:(cursor<points.length/3?'0':cursor>=points.length*2/3?'-100%':'-50%')+' 0'}}>{label(cursor)}</output>}
        </div>
    </div>
}

function Traffic({series,toolbar}){
    const [period,setPeriod]=useState('day')
    const daily=period==='day'
    const points=Object.entries(series[period]).map(([key,count])=>{
        const [year,month,day]=key.split('-')
        return {title:year+' 年 '+Number(month)+' 月'+(day?' '+Number(day)+' 日':''),short:day?month+'/'+day:Number(month)+'月',
            values:[count],detail:count===null?'无记录':number(count)+' 次浏览'}
    })
    const recorded=points.filter(p=>p.values[0]!==null)
    const today=Object.values(series.day).at(-1)
    return <>
        {createPortal(<div className="stats-switch">{[['day','近 30 天'],['month','近 12 个月']].map(([key,title])=>
            <button key={key} type="button" aria-pressed={period===key} onClick={()=>setPeriod(key)}>{title}</button>)}</div>,toolbar)}
        <div className="stats-legend">
            <span>{daily?'近 30 天':'近 12 个月'}浏览 <b>{recorded.length?number(sum(recorded.map(p=>p.values[0]))):'—'}</b></span>
            <span>今日浏览 <b>{today==null?'—':number(today)}</b></span>
        </div>
        {recorded.length>1 ? <Plot key={period} points={points} traffic/> :
            <p className="stats-start">{recorded.length?recorded[0].title+' · '+(daily?'已有一天的记录，记录满两天后显示折线图。':'已有一个月的数据，下个月起显示月度趋势。'):'这段时间暂无浏览记录。'}</p>}
    </>
}

function Publishing({years,toolbar}){
    const choices=Object.keys(years).sort().reverse()
    const [year,choose]=useState(choices[0])
    const totals=months=>[0,1].map(k=>sum(months.map(pair=>pair[k])))
    const series=year?years[year]:choices.slice().reverse().map(key=>totals(years[key]))
    const [posts,notes]=totals(series)
    const points=series.map((values,i)=>{
        const short=year?i+1+'月':choices[choices.length-1-i]
        return {values,short,title:year?year+' 年 '+short:short+' 年',detail:values[0]+' 篇文章 · '+values[1]+' 条说说'}
    })
    return <>
        {createPortal(<select value={year} aria-label="发布年份" onChange={e=>choose(e.target.value)}>
            <option value="">按年汇总</option>
            {choices.map(y=><option key={y} value={y}>{y} 年</option>)}
        </select>,toolbar)}
        <div className="stats-legend"><span>文章 <b>{number(posts)}</b></span><span>说说 <b>{number(notes)}</b></span></div>
        <Plot key={year} points={points}/>
    </>
}

function probeRequest(node,signal,extra={}){
    const {probe,page,nonce}=node.dataset
    return fetch(probe,{method:'POST',mode:'same-origin',cache:'no-store',signal,
        body:new URLSearchParams({action:'prism_stats_probe',page_id:page,nonce:nonce||'',...extra})})
}

function SpeedTest({node}){
    const [speed,setSpeed]=useState({})
    const controller=useRef()
    useEffect(()=>()=>controller.current?.abort(),[])
    async function test(){
        if(controller.current)return
        controller.current=new AbortController()
        const {signal}=controller.current
        const bytes=512*1024
        const measured={}
        try{
            for(const transfer of ['download','upload']){
                setSpeed({...measured,transfer})
                const data=transfer==='upload'?{transfer,payload:'x'.repeat(bytes)}:{transfer}
                const timeout=setTimeout(()=>controller.current.abort(),20000)
                try{
                    const start=performance.now()
                    const response=await probeRequest(node,signal,data)
                    if(!response.ok)throw Error()
                    const count=transfer==='download'?(await response.arrayBuffer()).byteLength:(await response.json()).data?.bytes
                    if(count!==bytes)throw Error()
                    measured[transfer]=(8*bytes/1000/Math.max(1,performance.now()-start)).toFixed(2)
                }finally{clearTimeout(timeout)}
            }
            setSpeed(measured)
        }catch{setSpeed({...measured,error:true})}
        finally{controller.current=null}
    }
    return <div className="probe-speed">
        <div><h3>浏览器与本站之间的传输速度</h3>
            <span>上下行各 512 KiB，含请求与服务器处理时间</span></div>
        <button className="stats-refresh" type="button" disabled={!!speed.transfer} onClick={test}>
            {speed.transfer?<RefreshCw size={15} aria-hidden="true"/>:<Gauge size={16} aria-hidden="true"/>}
            {speed.transfer?(speed.transfer==='download'?'下载中':'上传中'):'开始测速'}
        </button>
        <div role="status">{speed.download && <span>下载 <b>{speed.download} Mbps</b></span>}
            {speed.upload && <span>上传 <b>{speed.upload} Mbps</b></span>}
            {speed.error && <span>测速未完成，请重试。</span>}</div>
    </div>
}

function bytesText(value){
    const unit=Math.max(0,Math.min(5,Math.floor(Math.log2(value)/10)))
    return number(+((value/1024**unit).toFixed(unit?1:0)))+' '+['B','KiB','MiB','GiB','TiB','PiB'][unit]
}

function probeRates(host,previous){
    const seconds=host?.at-previous?.at
    const rates={}
    if(!(seconds>0 && seconds<=30))return rates
    if(host.cpu && previous.cpu){
        const total=host.cpu.total-previous.cpu.total
        const idle=host.cpu.idle-previous.cpu.idle
        if(total>0 && idle>=0 && idle<=total)rates.cpu=100*(1-idle/total)
    }
    if(host.network && previous.network){
        for(const key of ['rx','tx']){
            const diff=host.network[key]-previous.network[key]
            if(diff>=0)rates[key]=diff/seconds
        }
    }
    return rates
}

function HostStats({node,host,rates}){
    return <section className="stats-private">
        <h3>运行资源 <span>仅管理员可见</span></h3>
        <dl className="probe-resources">
            {Object.entries({cpu:'CPU',memory:'内存',disk:'站点磁盘',...(host.swap?{swap:'交换空间'}:{})}).map(([key,name])=>{
                const data=host[key]
                const percent=key==='cpu'?rates.cpu:data && 100*data.used/data.total
                return <div key={key}><dt>{name}</dt>
                    <dd>{percent==null?(data?'采样中':'未提供'):percent.toFixed(1)+'%'}
                        <i aria-hidden="true" style={{'--used':(percent??0)+'%'}}/>
                        {key!=='cpu' && data && <small>{bytesText(data.used)} / {bytesText(data.total)}</small>}
                    </dd></div>
            })}
        </dl>
        <dl className="probe-info">
            {['rx','tx'].map(key=><div key={key}><dt>网卡{key==='rx'?'下载':'上传'}</dt>
                <dd>{rates[key]!=null?bytesText(rates[key])+'/s':host.network?'采样中':'未提供'}
                    {host.network && <small>累计 {bytesText(host.network[key])}</small>}</dd></div>)}
            {Object.entries(host.info).map(([key,value])=><div key={key}><dt>{key}</dt><dd>{value||'未提供'}</dd></div>)}
        </dl>
        <SpeedTest node={node}/>
    </section>
}

function Probe({node,toolbar}){
    const [sample,setSample]=useState(null)
    const [busy,setBusy]=useState(true)
    const [sequence,refresh]=useState(0)
    const previous=useRef()
    useEffect(()=>{
        let controller,timer,disposed=false,visible=false,live=false
        async function check(){
            if(document.hidden||controller)return
            clearTimeout(timer)
            controller=new AbortController()
            const timeout=setTimeout(()=>controller.abort(),10000)
            setBusy(true)
            const start=performance.now()
            let delay=60000
            try{
                const response=await probeRequest(node,controller.signal)
                const result=await response.json()
                if(!response.ok||!result?.success)throw Error()
                if(disposed)return
                const {host}=result.data
                live=!!(host?.cpu||host?.network)
                if(live)delay=host.at-previous.current?.at<=30?5000:1300
                const rates=probeRates(host,previous.current)
                previous.current=host
                setSample({...result.data,rates,live,ms:Math.round(performance.now()-start),time:new Date().toLocaleTimeString('zh-CN',{hour12:false})})
            }catch{
                if(!disposed){
                    previous.current=null
                    live=false
                    setSample({error:true})
                }
            }finally{
                clearTimeout(timeout)
                controller=null
                if(!disposed){
                    setBusy(false)
                    if(!live||visible)timer=setTimeout(check,delay)
                }
            }
        }
        const observer=new IntersectionObserver(([entry])=>{
            visible=entry.isIntersecting
            if(!live)return
            if(visible)check()
            else clearTimeout(timer)
        })
        observer.observe(node)
        check()
        document.addEventListener('visibilitychange',check)
        return ()=>{
            disposed=true
            controller?.abort()
            clearTimeout(timer)
            observer.disconnect()
            document.removeEventListener('visibilitychange',check)
        }
    },[node,sequence])
    return <>
        {createPortal(<button className="stats-refresh" type="button" disabled={busy} onClick={()=>refresh(n=>n+1)}>
            <RefreshCw size={15} aria-hidden="true"/>{busy?'检测中':'重新检测'}</button>,toolbar)}
        {!sample||sample.error ? <p role="status">{sample?'暂时无法检测，请稍后重试。':'正在连接本站…'}</p> :
        <><dl className="stats-readings">
            <div><dt>WordPress</dt><dd>在线</dd></div>
            <div><dt>请求往返</dt><dd>{sample.ms} ms</dd></div>
            <div><dt>数据库查询</dt><dd>{sample.db==null?'异常':sample.db<0.01?'< 0.01 ms':sample.db+' ms'}</dd></div>
        </dl>
        <p>上次检测 {sample.time} · {sample.live?'探针可见时每 5 秒刷新':'页面可见时每分钟刷新'}</p>
        {sample.host && <HostStats host={sample.host} rates={sample.rates} node={node}/>}</>}
    </>
}

function renderPresence(counter,{online,location}){
    const count=counter.querySelector('[data-online]')
    if(!count)return
    if(Number.isInteger(online)){
        count.textContent=number(online)
        count.parentElement.hidden=false
    }
    const region=counter.querySelector('[data-location]')
    region.parentElement.hidden=!location?.label
    if(!location?.label)return
    region.textContent=location.label
    const flag=region.previousElementSibling
    const src=location.flag
    if(!src){
        flag.hidden=true
        flag.removeAttribute('src')
        return
    }
    if(flag.src===src)return
    flag.hidden=true
    flag.onload=()=>{flag.hidden=false}
    flag.src=src
}

async function recordPageview(counter,renderTraffic,heartbeat=false){
    try{
        const response=await fetch(counter.dataset.pageview,{
            method:'POST',mode:'same-origin',cache:'no-store',keepalive:true,
            headers:{'X-Prism-View':'1'},body:new URLSearchParams(heartbeat?{heartbeat:'1'}:{traffic:renderTraffic?'1':'0'})
        })
        if(!counter.isConnected || !response.ok || response.status===204)return
        const {success,data}=await response.json()
        if(!success || !counter.isConnected)return
        renderPresence(counter,data)
        if(heartbeat)return
        const article=document.querySelector('[data-post-views]')
        if(article && data.article!=null)article.textContent=data.article
        const total=counter.querySelector('.views-full')
        if(!total || data.total==null)return
        total.textContent=data.total
        const compact=counter.querySelector('.views-compact')
        if(compact)compact.textContent=data.total_compact ?? data.total
        const overview=document.querySelector('[data-total-views]')
        if(overview){
            overview.textContent=data.total
            overview.toggleAttribute('data-wide',data.wide)
        }
        if(data.traffic)renderTraffic?.(data.traffic)
    }catch{
        // Keep the server snapshot. Retrying a lost response could double-count this visit.
    }
}

function trackVisits(renderTraffic){
    const counter=document.querySelector('.foot-info[data-pageview]')
    if(!counter?.dataset.pageview)return
    recordPageview(counter,renderTraffic)
    if(!counter.querySelector('[data-online]'))return
    let last=Date.now()
    function ping(){
        if(document.hidden || !counter.isConnected || Date.now()-last<45000)return
        last=Date.now()
        recordPageview(counter,null,true)
    }
    const timer=setInterval(ping,60000)
    document.addEventListener('visibilitychange',ping)
    return ()=>{
        clearInterval(timer)
        document.removeEventListener('visibilitychange',ping)
    }
}

export function initStats(mount){
    const page=document.querySelector('.site-stats')
    const panel=page?.querySelector('[data-traffic]')
    let renderTraffic
    if(panel){
        const plot=mount(panel.querySelector('[data-plot]'))
        const toolbar=panel.querySelector('[data-period]')
        renderTraffic=series=>plot.render(<Traffic toolbar={toolbar} series={series}/>)
        renderTraffic(JSON.parse(panel.dataset.traffic))
    }
    const stopVisits=trackVisits(renderTraffic)
    if(!page)return stopVisits
    const publishing=page.querySelector('[data-publishing]')
    if(publishing){
        const years=JSON.parse(publishing.dataset.publishing)
        const toolbar=publishing.querySelector('[data-period]')
        if(Object.keys(years).length)mount(publishing.querySelector('[data-plot]')).render(<Publishing toolbar={toolbar} years={years}/>)
    }
    const node=page.querySelector('[data-probe]')
    if(node)mount(node).render(<Probe node={node} toolbar={page.querySelector('[data-refresh]')}/>)
    return stopVisits
}

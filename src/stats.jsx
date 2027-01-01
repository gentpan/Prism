import {useEffect,useState} from 'react'
import {createPortal} from 'react-dom'
import {RefreshCw} from 'lucide-react'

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
            <span>累计浏览 <b>{recorded.length?number(sum(recorded.map(p=>p.values[0]))):'—'}</b></span>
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

function Probe({node,toolbar}){
    const [sample,setSample]=useState(null)
    const [busy,setBusy]=useState(true)
    const [sequence,refresh]=useState(0)
    useEffect(()=>{
        let controller,timer,disposed=false
        const {probe,page,nonce}=node.dataset
        async function check(){
            if(document.hidden||controller)return
            clearTimeout(timer)
            controller=new AbortController()
            const timeout=setTimeout(()=>controller.abort(),10000)
            setBusy(true)
            const start=performance.now()
            try{
                const response=await fetch(probe,{method:'POST',mode:'same-origin',cache:'no-store',signal:controller.signal,
                    body:new URLSearchParams({action:'prism_stats_probe',page_id:page,nonce:nonce||''})})
                const result=await response.json()
                if(!response.ok||!result?.success)throw Error()
                if(!disposed)setSample({...result.data,ms:Math.round(performance.now()-start),time:new Date().toLocaleTimeString('zh-CN',{hour12:false})})
            }catch{
                if(!disposed)setSample({error:true})
            }finally{
                clearTimeout(timeout)
                controller=null
                if(!disposed){
                    setBusy(false)
                    timer=setTimeout(check,60000)
                }
            }
        }
        check()
        document.addEventListener('visibilitychange',check)
        return ()=>{
            disposed=true
            controller?.abort()
            clearTimeout(timer)
            document.removeEventListener('visibilitychange',check)
        }
    },[node,sequence])
    return <>
        {createPortal(<button className="stats-refresh" type="button" disabled={busy} onClick={()=>refresh(n=>n+1)}>
            <RefreshCw size={15} aria-hidden="true"/>{busy?'检测中':'重新检测'}</button>,toolbar)}
        <div role="status">
            {!sample||sample.error ? <p>{sample?'暂时无法检测，请稍后重试。':'正在连接本站…'}</p> :
            <><dl className="stats-readings">
                <div><dt>WordPress</dt><dd>在线</dd></div>
                <div><dt>请求往返</dt><dd>{sample.ms} ms</dd></div>
                <div><dt>数据库查询</dt><dd>{sample.db==null?'异常':sample.db<0.01?'< 0.01 ms':sample.db+' ms'}</dd></div>
            </dl>
            <p>上次检测 {sample.time} · 页面可见时每分钟刷新</p>
            {sample.host && <div className="stats-private"><h3>运行资源 <span>仅管理员可见</span></h3>
                <dl className="stats-readings">{Object.entries(sample.host).map(([k,v])=><div key={k}><dt>{k}</dt><dd>{v}</dd></div>)}</dl>
            </div>}</>}
        </div>
    </>
}

export function initStats(mount){
    const page=document.querySelector('.site-stats')
    if(!page)return
    for(const panel of page.querySelectorAll('[data-traffic],[data-publishing]')){
        const toolbar=panel.querySelector('[data-period]')
        const years=JSON.parse(panel.dataset.publishing||'{}')
        if(panel.dataset.traffic)mount(panel.querySelector('[data-plot]')).render(<Traffic toolbar={toolbar} series={JSON.parse(panel.dataset.traffic)}/>)
        else if(Object.keys(years).length)mount(panel.querySelector('[data-plot]')).render(<Publishing toolbar={toolbar} years={years}/>)
    }
    const node=page.querySelector('[data-probe]')
    if(node)mount(node).render(<Probe node={node} toolbar={page.querySelector('[data-refresh]')}/>)
}

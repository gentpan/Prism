import {query,localWeather,locateWeather} from './weather'
/* global wp, prismWeather */
;(() => {
    const {createElement:h,useState}=wp.element
    const {labels}=prismWeather
    const empty={kind:'',temperature:'',provider:''}
    const key='_prism_weather'
    const placeKey='_prism_note_place'
    function Weather({value,place,onChange}){
        const [city,setCity]=useState('')
        const [places,setPlaces]=useState([])
        const [pending,setPending]=useState(false)
        const [message,status]=useState('')
        async function run(action){
            if(pending)return
            setPending(true)
            status('查询中…')
            try{await action()}
            catch(e){
                status(e.code===1?'未获得定位权限，可搜索城市或手动填写。':'未能获取天气，请重试或手动填写。')
            }finally{setPending(false)}
        }
        async function search(){
            const {results=[]}=await query('https://geocoding-api.open-meteo.com/v1/search',{
                name:city.trim(),count:5,language:'zh'
            })
            setPlaces(results)
            status(results.length?'选择城市获取天气。':'没有匹配的城市，请换个名称。')
        }
        async function forecast(coords){
            const result=coords ? {place:coords.name,weather:await localWeather(coords)} : await locateWeather(!place.trim())
            onChange(result.weather || value,place.trim()?place:result.place || '')
            setCity('')
            setPlaces([])
            status(result.message || '已更新，请确认公开地点后保存。')
        }
        async function locate(){
            if(!navigator.geolocation || !window.isSecureContext){
                status('浏览器不支持定位或站点未启用 HTTPS，请搜索城市。')
                return
            }
            await forecast()
        }
        const manual=change=>{status('');onChange({...value,...change,provider:''},place)}
        const button=(text,click,disabled=false)=>h('button',{type:'button',className:'button',onClick:click,disabled:pending||disabled},text)
        return h('div',{className:'prism-editor-fields prism-note-weather'},
            h('label',null,'公开地点',h('input',{type:'text',maxLength:80,placeholder:'选填，可修改或清空',value:place,
                disabled:pending,onChange:e=>{status('');onChange(value,e.target.value)}})),
            h('div',{className:'prism-weather-fields'},
                h('label',null,'天气状况',h('select',{value:value.kind,disabled:pending,
                    onChange:e=>e.target.value?manual({kind:e.target.value}):manual(empty)},
                    h('option',{value:''},'不显示'),
                    ...Object.entries(labels).map(([id,name])=>h('option',{key:id,value:id},name)))),
                h('label',null,'温度（°C）',h('input',{type:'number',placeholder:'可选',min:-100,max:100,
                    value:value.temperature,disabled:pending||!value.kind,onChange:e=>manual({temperature:e.target.value})}))
            ),
            h('p',null,'保存查询时的天气。手动填写无需定位，选“不显示”可清除。'),
            h('label',null,'按城市查询',h('input',{type:'search',value:city,placeholder:'输入城市名',disabled:pending,
                onChange:e=>{setCity(e.target.value);setPlaces([]);status('')},
                onKeyDown:e=>{if(e.key==='Enter'&&!e.nativeEvent.isComposing){e.preventDefault();if(city.trim().length>=2)run(search)}}})),
            h('div',{className:'prism-editor-actions'},
                button('搜索城市',()=>run(search),city.trim().length<2),button('使用定位',()=>run(locate))),
            message && h('p',{role:'status'},message),
            places.length>0 && h('div',{className:'prism-weather-results'},...places.map(place=>
                h('button',{key:place.id,type:'button',className:'button-link',disabled:pending,onClick:()=>run(()=>forecast(place))},
                    [...new Set([place.name,place.admin1,place.country].filter(Boolean))].join(' · '))))
        )
    }
    function Block(){
        const meta=wp.data.useSelect(select=>select('core/editor').getEditedPostAttribute('meta'),[])
        return h(wp.editor.PluginDocumentSettingPanel,{name:'snapshot',title:'地点与天气'},
            h(Weather,{value:meta?.[key]||empty,place:meta?.[placeKey]??prismWeather.place,
                onChange:(next,label)=>wp.data.dispatch('core/editor').editPost({meta:{[key]:next,[placeKey]:label}})}))
    }
    function Classic(){
        const [value,setValue]=useState(prismWeather.value)
        const [place,setPlace]=useState(prismWeather.place)
        return h(wp.element.Fragment,null,h(Weather,{value,place,onChange:(next,label)=>{setValue(next);setPlace(label)}}),
            h('input',{type:'hidden',name:'prism_note_place',value:place}),
            ...Object.entries(value).map(([field,v])=>h('input',{type:'hidden',key:field,name:'prism_weather['+field+']',value:v})))
    }
    if(prismWeather.block)wp.plugins.registerPlugin('prism-note-weather',{render:Block})
    else wp.domReady(()=>{
        const node=document.getElementById('prism-weather-editor')
        if(node)wp.element.createRoot(node).render(h(Classic))
    })
})()

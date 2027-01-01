/* global wp, prismWeather */
;(() => {
    const {createElement:h,useState}=wp.element
    const {labels}=prismWeather
    const empty={kind:'',temperature:'',provider:''}
    const key='_prism_weather'
    function condition(code,day){
        if(code===0)return day?'sun':'moon'
        if([1,2].includes(code))return 'partly'
        if(code===3)return 'cloud'
        if([45,48].includes(code))return 'fog'
        if([71,73,75,77,85,86].includes(code))return 'snow'
        if([95,96,99].includes(code))return 'storm'
        if([51,53,55,56,57,61,63,65,66,67,80,81,82].includes(code))return 'rain'
    }
    async function query(endpoint,params){
        const controller=new AbortController()
        const timer=setTimeout(()=>controller.abort(),10000)
        try{
            const response=await fetch(endpoint+'?'+new URLSearchParams(params),{
                signal:controller.signal,credentials:'omit',referrerPolicy:'no-referrer',redirect:'error',cache:'no-store'
            })
            if(!response.ok)throw Error()
            return await response.json()
        }finally{clearTimeout(timer)}
    }
    function Weather({value,onChange}){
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
        async function forecast({latitude,longitude}){
            // Round before the request. Neither coordinates nor city names enter post meta.
            const {current}=await query('https://api.open-meteo.com/v1/forecast',{
                latitude:latitude.toFixed(1),longitude:longitude.toFixed(1),
                current:'temperature_2m,weather_code,is_day'
            })
            const kind=condition(current.weather_code,current.is_day)
            if(!kind || !Number.isFinite(current.temperature_2m))throw Error()
            onChange({kind,temperature:String(Math.round(current.temperature_2m)),provider:'open-meteo'})
            setCity('')
            setPlaces([])
            status('已填入当前天气，保存说说后生效。')
        }
        async function locate(){
            if(!navigator.geolocation || !window.isSecureContext){
                status('浏览器不支持定位或站点未启用 HTTPS，请搜索城市。')
                return
            }
            const {coords}=await new Promise((resolve,reject)=>navigator.geolocation.getCurrentPosition(resolve,reject,{
                enableHighAccuracy:false,timeout:10000,maximumAge:300000
            }))
            await forecast(coords)
        }
        const manual=change=>{status('');onChange({...value,...change,provider:''})}
        const button=(text,click,disabled=false)=>h('button',{type:'button',className:'button',onClick:click,disabled:pending||disabled},text)
        return h('div',{className:'prism-editor-fields prism-note-weather'},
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
                    [...new Set([place.name,place.admin1,place.country].filter(Boolean))].join(' · ')))),
            h('p',null,'查询时会将城市名或取整到 0.1° 的坐标发给 ',
                h('a',{href:'https://open-meteo.com/en/terms',target:'_blank',rel:'noopener noreferrer'},'Open-Meteo'),
                '。免费接口仅限非商业用途。站点不保存位置。')
        )
    }
    function Block(){
        const value=wp.data.useSelect(select=>select('core/editor').getEditedPostAttribute('meta')?.[key],[])
        return h(wp.editor.PluginDocumentSettingPanel,{name:'snapshot',title:'天气'},
            h(Weather,{value:value||empty,onChange:next=>wp.data.dispatch('core/editor').editPost({meta:{[key]:next}})}))
    }
    function Classic(){
        const [value,setValue]=useState(prismWeather.value)
        return h(wp.element.Fragment,null,h(Weather,{value,onChange:setValue}),
            ...Object.entries(value).map(([field,v])=>h('input',{type:'hidden',key:field,name:'prism_weather['+field+']',value:v})))
    }
    if(prismWeather.block)wp.plugins.registerPlugin('prism-note-weather',{render:Block})
    else wp.domReady(()=>{
        const node=document.getElementById('prism-weather-editor')
        if(node)wp.element.createRoot(node).render(h(Classic))
    })
})()

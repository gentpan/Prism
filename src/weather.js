function condition(code,day){
    if(code===0)return day?'sun':'moon'
    if([1,2].includes(code))return 'partly'
    if(code===3)return 'cloud'
    if([45,48].includes(code))return 'fog'
    if([71,73,75,77,85,86].includes(code))return 'snow'
    if([95,96,99].includes(code))return 'storm'
    if([51,53,55,56,57,61,63,65,66,67,80,81,82].includes(code))return 'rain'
}
export async function query(endpoint,params){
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

function approximate({latitude,longitude}){
    return {latitude:latitude.toFixed(1),longitude:longitude.toFixed(1)}
}

export async function localWeather(coords){
    const {current}=await query('https://api.open-meteo.com/v1/forecast',{
        ...approximate(coords),
        current:'temperature_2m,weather_code,is_day'
    })
    const kind=condition(current.weather_code,current.is_day)
    if(!kind || !Number.isFinite(current.temperature_2m))throw Error()
    return {kind,temperature:String(Math.round(current.temperature_2m)),provider:'open-meteo'}
}

async function cityName(coords){
    // Only the current browser location is eligible. Never look up stored posts or search results.
    const {city,locality,principalSubdivision}=await query('https://api.bigdatacloud.net/data/reverse-geocode-client',{
        ...approximate(coords),localityLanguage:'zh'
    })
    const district=typeof locality==='string' && /[区县市]$/.test(locality) ? locality : ''
    return [city,district,principalSubdivision].find(name=>typeof name==='string' && name.trim())?.trim().slice(0,80) || ''
}

export async function locateWeather(findPlace){
    const {coords}=await new Promise((resolve,reject)=>navigator.geolocation.getCurrentPosition(resolve,reject,{
        enableHighAccuracy:false,timeout:10000,maximumAge:300000
    }))
    const [weather,place]=await Promise.all([
        localWeather(coords).catch(()=>null),
        findPlace ? cityName(coords).catch(()=>'') : ''
    ])
    const message=!weather && findPlace && !place ? '未能获取地点和天气，可手动填写地点。'
        : !weather ? '未能获取天气，可以稍后重试。'
        : findPlace && !place ? '已获取天气，地点请手动填写。' : ''
    return {weather,place,message}
}

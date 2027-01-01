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

export async function localWeather({latitude,longitude}){
    // Round before the request. Neither coordinates nor city names enter post meta.
    const {current}=await query('https://api.open-meteo.com/v1/forecast',{
        latitude:latitude.toFixed(1),longitude:longitude.toFixed(1),
        current:'temperature_2m,weather_code,is_day'
    })
    const kind=condition(current.weather_code,current.is_day)
    if(!kind || !Number.isFinite(current.temperature_2m))throw Error()
    return {kind,temperature:String(Math.round(current.temperature_2m)),provider:'open-meteo'}
}

export async function locateWeather(){
    const {coords}=await new Promise((resolve,reject)=>navigator.geolocation.getCurrentPosition(resolve,reject,{
        enableHighAccuracy:false,timeout:10000,maximumAge:300000
    }))
    return localWeather(coords)
}

import {Check} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {GlassSlideToConfirm} from './glass/glass-slide-to-confirm'
import {LoadingRing} from './loading'

// Fetch doesn't report upload progress. Keep the same response handling for both transports.
function uploadForm(url,body,headers,onProgress){
    return new Promise((resolve,reject)=>{
        if(new URL(url,location.href).origin!==location.origin)throw new TypeError()
        const request=new XMLHttpRequest()
        request.open('POST',url)
        request.responseType='blob'
        for(const [key,value] of Object.entries(headers))request.setRequestHeader(key,value)
        request.upload.onprogress=event=>{
            if(event.lengthComputable && event.total)onProgress(Math.floor(event.loaded*100/event.total))
        }
        request.upload.onload=()=>onProgress(100)
        request.onerror=request.onabort=request.ontimeout=()=>reject(new TypeError())
        request.onload=()=>{
            if(request.status<200 || [204,205,304].includes(request.status))return reject(new TypeError())
            if(request.status===413)return reject(new Error('图片总大小超过服务器限制，请减少图片后重试。'))
            resolve(new Response(request.response,{status:request.status}))
        }
        request.send(body)
    })
}

export async function sendForm(url,body,onProgress){
    const headers=body.has('comment_post_ID')?{'X-Prism-Comment':'1'}:{}
    const response=onProgress ? await uploadForm(url,body,headers,onProgress)
        : await fetch(url,{method:'POST',body,mode:'same-origin',redirect:'error',headers})
    if(!response.headers.get('content-type')?.includes('application/json')){
        const doc=new DOMParser().parseFromString(await response.text(),'text/html')
        throw new Error(doc.querySelector('.wp-die-message p,.wp-die-message')?.textContent.trim() || '请刷新页面后重试。')
    }
    const {success,data}=await response.json()
    if(!response.ok || !success || !data)throw new Error(typeof data==='string'?data:'操作失败，请重试。')
    if(data.edit?.seconds!=null)data.edit.until=Date.now()+data.edit.seconds*1000
    return data
}

function feedback(state,label){
    return <span className="comment-feedback" data-state={state} data-glass-host="" aria-hidden="true">
        <GlassLayer material="tinted" swell={false} pull={false}/>
        {state==='pending'?<LoadingRing/>:<Check strokeWidth={3}/>}
        <span>{label}</span>
    </span>
}

export function CommentSubmit(props){
    return <GlassSlideToConfirm {...props} hint={false} shimmer={false} threshold={1} allowFlick={false}
        className="comment-slide" fillClassName="slide-fill" pendingLabel="提交中" renderFeedback={feedback}>
        滑动提交评论
    </GlassSlideToConfirm>
}

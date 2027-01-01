import {Check} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {GlassSlideToConfirm} from './glass/glass-slide-to-confirm'
import {LoadingRing} from './loading'

export async function sendForm(url,body){
    const headers=body.has('comment_post_ID')?{'X-Prism-Comment':'1'}:{}
    const response=await fetch(url,{method:'POST',body,mode:'same-origin',redirect:'error',headers})
    if(!response.headers.get('content-type')?.includes('application/json')){
        const doc=new DOMParser().parseFromString(await response.text(),'text/html')
        throw new Error(doc.querySelector('.wp-die-message p,.wp-die-message')?.textContent.trim() || '请刷新页面后重试。')
    }
    const {success,data}=await response.json()
    if(!response.ok || !success || !data)throw new Error(typeof data==='string'?data:'操作失败，请重试。')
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

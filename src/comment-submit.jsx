import {Check} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {GlassSlideToConfirm} from './glass/glass-slide-to-confirm'
import {LoadingRing} from './loading'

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

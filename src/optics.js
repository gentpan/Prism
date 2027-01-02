import {createElement} from 'react'
import {X} from 'lucide-react'
import {GlassButton} from './glass/glass-button'

// Let the frosted face carry contrast over photos, leaving just a thin rim.
const navOptics={
    outlineColor:'#101010',outlineAlpha:.105,outlineWidth:.75,
    bevel:.48,inner:.08,reflection:.38,caustic:.12,mirror:.18,
    rim:.7,shadow:.12,shadowOffset:.38,shadowSoftness:1.25,
    dark:{outlineColor:'#fff',outlineAlpha:.18}
}
export const navGlass={tint:.86,blur:14,optics:navOptics}
export const roundGlass={tint:.74,optics:{...navOptics,outlineAlpha:.13,shadow:.16}}

// Small controls over a plain comment card need a stronger rim than the header.
export const commentGlass={tint:.64,optics:{...roundGlass.optics,inner:.32,bevel:.78,reflection:.64,caustic:.22,shadow:.32}}

export function DialogClose({label='关闭',disabled,onClick}){
    return createElement(GlassButton,{
        ...commentGlass,type:'button',className:'dialog-close','aria-label':label,disabled,onClick
    },createElement(X,{'aria-hidden':true}))
}

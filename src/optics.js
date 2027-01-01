// Let the frosted face carry contrast over photos, leaving just a thin rim.
const navOptics={
    outlineColor:'#101010',outlineAlpha:.105,outlineWidth:.75,
    bevel:.48,inner:.08,reflection:.38,caustic:.12,mirror:.18,
    rim:.7,shadow:.12,shadowOffset:.38,shadowSoftness:1.25,
    dark:{outlineColor:'#fff',outlineAlpha:.18}
}
export const navGlass={tint:.86,blur:14,optics:navOptics}
// Limit refraction to the edges of the full-width article header.
export const readerGlass={
    tint:.25,blur:4,
    optics:{...navOptics,bendMode:'bezel',bendDepth:.38,refraction:1.5,dispersion:.12,
        rimShine:.5,frostEdge:.72,saturation:1.28,dark:{...navOptics.dark,tint:.52}}
}
export const roundGlass={tint:.74,optics:{...navOptics,outlineAlpha:.13,shadow:.16}}

// Small controls over a plain comment card need a stronger rim than the header.
export const commentGlass={tint:.64,optics:{...roundGlass.optics,inner:.32,bevel:.78,reflection:.64,caustic:.22,shadow:.32}}

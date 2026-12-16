#!/usr/bin/env python3
"""Builds public/assets/themes.css from the palettes below and checks text contrast (WCAG).
Add or tweak a theme here, run `python3 tools/gen_themes.py`, and list it in app/theme.php (THEMES)."""
import os, sys

def hx(c): c=c.lstrip('#'); return tuple(int(c[i:i+2],16) for i in (0,2,4))
def tohex(t): return '#%02x%02x%02x' % tuple(max(0,min(255,round(v))) for v in t)
def mix(a,b,t):  # t of a, rest b
    A,B=hx(a),hx(b); return tohex([A[i]*t+B[i]*(1-t) for i in range(3)])
def lum(c):
    def f(v): v/=255; return v/12.92 if v<=0.03928 else ((v+0.055)/1.055)**2.4
    r,g,b=hx(c); return 0.2126*f(r)+0.7152*f(g)+0.0722*f(b)
def cr(a,b):
    la,lb=lum(a),lum(b); hi,lo=max(la,lb),min(la,lb); return (hi+0.05)/(lo+0.05)
def pick_ink(bg): return '#ffffff' if cr('#ffffff',bg)>=cr('#10151c',bg) else '#10151c'
def fix(color, against, target, dark):   # nudge a text colour until it reads on every background in `against`
    c=color
    for _ in range(40):
        if all(cr(c,b)>=target for b in against): return c
        c=mix('#ffffff' if dark else '#000000', c, 0.06) if True else c
    return c

LIGHT_STATUS=dict(ok='#15803d',warn='#b45309',bad='#c02626',info='#1d4ed8')
DARK_STATUS =dict(ok='#4ade80',warn='#fbbf24',bad='#f87171',info='#60a5fa')

T={  # key: scheme, bg, card, ink, muted, line, nav, accent, accent_d, brand_line, login(a,b,c)
 'light':     dict(s='light',bg='#f3f6f8',card='#ffffff',ink='#17232f',muted='#5d7083',line='#e3e9ee',nav='#0e1a29',accent='#0f766e',accent_d='#0b5c56',brand='#8fd3dd',login=('#22a98c','#1b8fa3','#2563a8')),
 'dark':      dict(s='dark', bg='#0b1220',card='#131c2e',ink='#e5ecf4',muted='#9aa9bd',line='#25324a',nav='#070d18',accent='#2dd4bf',accent_d='#5eead4',brand='#3b7f8a',login=('#22a98c','#1b8fa3','#2563a8')),
 'cloud':     dict(s='light',bg='#eaf1fa',card='#ffffff',ink='#1b2b3f',muted='#586c85',line='#d6e2f1',nav='#243f66',accent='#2563eb',accent_d='#1d4ed8',brand='#a9c8f5',login=('#60a5fa','#3b82f6','#6366f1')),
 'ocean':     dict(s='light',bg='#e8f5f8',card='#ffffff',ink='#0c2a36',muted='#4f6b78',line='#cfe6ec',nav='#083a55',accent='#0e7490',accent_d='#0b5c72',brand='#7fd0e3',login=('#06b6d4','#0e7490','#0369a1')),
 'christmas': dict(s='light',bg='#f8f4ee',card='#ffffff',ink='#1f2a24',muted='#5f6e65',line='#e6e0d4',nav='#123a2c',accent='#b3202a',accent_d='#8f1a22',brand='#e8c15a',login=('#c1272d','#168a4b','#c1272d')),
 'newyear':   dict(s='dark', bg='#120f24',card='#1c1836',ink='#f4efe0',muted='#b4adcc',line='#322c57',nav='#0a0716',accent='#f5c542',accent_d='#ffd866',brand='#d9a91a',login=('#f5c542','#c084fc','#6366f1')),
 'valentines':dict(s='light',bg='#fff1f4',card='#ffffff',ink='#3b1220',muted='#82505f',line='#f4d6de',nav='#5b1230',accent='#d6336c',accent_d='#b02558',brand='#f5a3bd',login=('#f43f5e','#d6336c','#9333ea')),
 'sakura':    dict(s='light',bg='#fff5f8',card='#ffffff',ink='#33202a',muted='#7a5a68',line='#f3dde5',nav='#3d2338',accent='#be185d',accent_d='#9d174d',brand='#f5b8cf',login=('#f472b6','#db2777','#a855f7')),
 'summer':    dict(s='light',bg='#fff8e6',card='#ffffff',ink='#2a2410',muted='#6b6040',line='#f1e4bd',nav='#0b5d7a',accent='#ea580c',accent_d='#fb7c2d',brand='#ffd166',login=('#f59e0b','#ea580c','#0891b2')),
 'autumn':    dict(s='light',bg='#faf2e7',card='#fffdf9',ink='#2d1f14',muted='#755f4c',line='#eadcc8',nav='#3b2314',accent='#b45309',accent_d='#92400e',brand='#e3a15a',login=('#d97706','#b45309','#9a3412')),
 'space':     dict(s='dark', bg='#060818',card='#0e1230',ink='#e8ecff',muted='#a3acd6',line='#242a5a',nav='#03040f',accent='#8b7bff',accent_d='#a99dff',brand='#5b6bd6',login=('#6366f1','#8b5cf6','#06b6d4')),
 'halloween': dict(s='dark', bg='#140c1c',card='#1f1429',ink='#f1e9f7',muted='#b9a8c9',line='#37244a',nav='#0b0610',accent='#f97316',accent_d='#fb923c',brand='#7c3aed',login=('#f97316','#7c3aed','#4c1d95')),
}

def vars_for(t):
    dark = t['s']=='dark'
    st = dict(DARK_STATUS if dark else LIGHT_STATUS)
    card=t['card']; k=0.2 if dark else 0.13
    v={}
    muted=fix(t['muted'],[card,t['bg']],4.5,dark)
    ink=t['ink']
    tint={n:mix(st[n],card,k) for n in st}
    tint['accent']=mix(t['accent'],card,k)
    tint['neutral']=mix(muted,card,k)
    for n in st: st[n]=fix(st[n],[tint[n],card],4.5,dark)
    accent_text = fix(t['accent'],[tint['accent']],3.0,dark)   # accent used for icons on its tint
    nav=t['nav']
    v.update({
     'bg':t['bg'],'card':card,'ink':ink,'muted':muted,'line':t['line'],'nav':nav,
     'accent':t['accent'],'accent-d':t['accent_d'],'accent-ink':pick_ink(t['accent']),'accent-fg':accent_text,'accent-b':fix(t['accent'],[tint['accent']],4.5,dark),
     'ok':st['ok'],'warn':st['warn'],'bad':st['bad'],'info':st['info'],
     'ok-ink':pick_ink(st['ok']),'bad-ink':pick_ink(st['bad']),
     'accent-t':tint['accent'],'ok-t':tint['ok'],'warn-t':tint['warn'],'bad-t':tint['bad'],'info-t':tint['info'],'neutral-t':tint['neutral'],
     'neutral-ink':mix(ink,card,0.78),
     'nav-ink':mix('#ffffff',nav,0.82),'nav-strong':'#ffffff','nav-muted':fix(mix('#ffffff',nav,0.6),[nav],4.5,True),
     'avatar-bg':mix('#ffffff',nav,0.16),'brand-line':t['brand'],
     'input-bg':mix('#ffffff',card,0.05) if dark else card,'input-line':mix(ink,card,0.3 if dark else 0.22),
     'btn-hover':mix(ink,card,0.08),'row-hover':mix(ink,card,0.05),'code-bg':mix(ink,card,0.1),'bad-line':mix(st['bad'],card,0.4),
     'login-a':t['login'][0],'login-b':t['login'][1],'login-c':t['login'][2],
    })
    return v

def block(sel,t):
    v=vars_for(t)
    body=';'.join(f'--{k}:{val}' for k,val in v.items())
    return f"{sel}{{color-scheme:{t['s']};{body}}}\n"

def main():
    out=["/* Generated by tools/gen_themes.py. Edit the palettes there, not here. */\n"]
    out.append(block(':root,html[data-theme="light"],html[data-theme="system"]',T['light']))
    out.append('@media (prefers-color-scheme:dark){'+block('html[data-theme="system"]',T['dark']).rstrip('\n')+'}\n')
    for k,t in T.items():
        if k!='light': out.append(block(f'html[data-theme="{k}"]',t))
    css=open(os.path.join(os.path.dirname(__file__),'themes_extra.css')).read() if os.path.exists(os.path.join(os.path.dirname(__file__),'themes_extra.css')) else ''
    path=os.path.join(os.path.dirname(__file__),'..','public','assets','themes.css')
    open(path,'w').write(''.join(out)+css)
    # report
    bad=0
    for k,t in T.items():
        v=vars_for(t)
        checks=[('ink/bg',v['ink'],v['bg'],4.5),('ink/card',v['ink'],v['card'],4.5),('muted/card',v['muted'],v['card'],4.5),
                ('accent-ink/accent',v['accent-ink'],v['accent'],4.5),('accent-ink/accent-d',v['accent-ink'],v['accent-d'],4.5),
                ('nav-ink/nav',v['nav-ink'],v['nav'],4.5),('nav-muted/nav',v['nav-muted'],v['nav'],4.5),('white/accent(active nav)',v['accent-ink'],v['accent'],4.5),
                ('ok/ok-t',v['ok'],v['ok-t'],4.5),('warn/warn-t',v['warn'],v['warn-t'],4.5),('bad/bad-t',v['bad'],v['bad-t'],4.5),('info/info-t',v['info'],v['info-t'],4.5),
                ('accent-b/accent-t (badge)',v['accent-b'],v['accent-t'],4.5),
                ('neutral-ink/neutral-t',v['neutral-ink'],v['neutral-t'],4.5),('ok-ink/ok',v['ok-ink'],v['ok'],4.5),('bad-ink/bad',v['bad-ink'],v['bad'],4.5),
                ('ink/input-bg',v['ink'],v['input-bg'],4.5),('bad/card',v['bad'],v['card'],4.5)]
        for name,a,b,need in checks:
            r=cr(a,b)
            if r<need: bad+=1; print(f'LOW {k:11} {name:28} {r:4.2f} < {need}  ({a} on {b})')
    print('contrast problems:',bad)
    return bad
if __name__=='__main__': sys.exit(1 if main() else 0)

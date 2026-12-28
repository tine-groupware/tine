import { contrastColors } from 'Tinebase/util/contrastColors'

describe('contrastColors', () => {
  test('parseColor reads hex and rgb(a) colors', () => {
    expect(contrastColors.parseColor('#fff')).toEqual({ r: 255, g: 255, b: 255, a: 1 })
    expect(contrastColors.parseColor('#3C4D55')).toEqual({ r: 60, g: 77, b: 85, a: 1 })
    expect(contrastColors.parseColor('rgb(60, 77, 85)')).toEqual({ r: 60, g: 77, b: 85, a: 1 })
    expect(contrastColors.parseColor('rgba(0, 0, 0, 0)')).toEqual({ r: 0, g: 0, b: 0, a: 0 })
    expect(contrastColors.parseColor('rgba(0, 0, 0, 0.5)')).toEqual({ r: 0, g: 0, b: 0, a: 0.5 })
    expect(contrastColors.parseColor('transparent')).toEqual({ r: 0, g: 0, b: 0, a: 0 })
  })

  test('parseColor returns null for values that are no color', () => {
    expect(contrastColors.parseColor('inherit')).toBeNull()
    expect(contrastColors.parseColor('')).toBeNull()
  })

  test('a transparent background shows the background behind it', () => {
    const white = contrastColors.parseColor('#ffffff')
    expect(contrastColors.blend(contrastColors.parseColor('rgba(0, 0, 0, 0)'), white)).toEqual(white)
    expect(contrastColors.blend(contrastColors.parseColor('#000000'), white)).toEqual({ r: 0, g: 0, b: 0, a: 1 })
    expect(contrastColors.blend(contrastColors.parseColor('rgba(0, 0, 0, 0.2)'), white)).toEqual({ r: 204, g: 204, b: 204, a: 1 })
  })

  test('getReadableFg replaces colors that are not readable on the background', () => {
    const readable = (fg, bg) => contrastColors.getReadableFg(contrastColors.parseColor(fg), contrastColors.parseColor(bg))
    // default text color of the dark mode on a white box of the mail
    expect(readable('#f1f1f1', '#ffffff')).toBe(contrastColors.darkFg)
    // default link color of the dark mode on a white box of the mail
    expect(readable('#6c9ad9', '#ffffff')).toBe(contrastColors.darkFg)
    // dark text of the mail on the dark background
    expect(readable('rgb(60, 77, 85)', '#222222')).toBe(contrastColors.lightFg)
    expect(readable('#0000ff', '#222222')).toBe(contrastColors.lightFg)
  })

  test('getReadableFg keeps readable and invisible colors', () => {
    const readable = (fg, bg) => contrastColors.getReadableFg(contrastColors.parseColor(fg), contrastColors.parseColor(bg))
    expect(readable('#f1f1f1', '#222222')).toBeNull()
    expect(readable('#6c9ad9', '#222222')).toBeNull()
    expect(readable('rgb(60, 77, 85)', '#ffffff')).toBeNull()
    expect(readable('#cc0000', '#ffffff')).toBeNull()
    // hidden preheader
    expect(readable('transparent', '#ffffff')).toBeNull()
  })
})

/**
 * Adjusts colors of html element
 * @param {Element} element
 */

const contrastColors = {
  lightFg: '#FFFFFF',
  darkFg: '#171717',
  lightBg: '#F3F6F7',
  darkBg: '#171717',
  darkMode: false,
  // texts with a lower contrast ratio (WCAG 2) to their background get another color
  minContrast: 3,

  findBackground: (element, brightnesses = [], isRoot = true) => {
    if (element.innerHTML === '') {
      return;
    }

    _.forEach(element.children, (c) => {
      if (c.classList.contains('felamimail-body-signature-current')) {
        return;
      }
      if (c.classList.contains('felamimail-body-blockquote') || c.classList.contains('felamimail-body-forwarded')) {
        contrastColors.findBackground(c)
      } else {
        contrastColors.findBackground(c, brightnesses, false)
      }
    })

    let bgColor = element.style.getPropertyValue('background-color'),
        fgColor = element.style.getPropertyValue('color')

    if (element.tagName === 'FONT' && fgColor === '') {
      fgColor = element.getAttribute('color') || ''
    }

    if (contrastColors.isTransparent(bgColor) && fgColor !== '' && fgColor !== 'inherit') {
      // the computed color resolves color names
      const color = contrastColors.parseColor(getComputedStyle(element).color)
      if (color && color.a > 0) {
        brightnesses.push(contrastColors.getBrightness(`rgb(${color.r}, ${color.g}, ${color.b})`))
      }
    }

    if (isRoot) {
      // without text colors in the mail the root keeps its background, but boxes with an own background may need
      // another text color
      if (brightnesses.length > 0) {
        const brightness = brightnesses.reduce((a, current) => a + current, 0) / brightnesses.length
        const computedBg = getComputedStyle(element).backgroundColor

        if (brightness > 160) {
          if (contrastColors.getBrightness(computedBg) > 160
            || computedBg === 'rgba(0, 0, 0, 0)')
          {
            element.style.backgroundColor = contrastColors.darkBg
            element.style.color = contrastColors.lightFg
          }
        } else if (brightness < 95) {
          if (contrastColors.getBrightness(computedBg) < 95) {
            element.style.backgroundColor = contrastColors.lightBg
            element.style.color = contrastColors.darkFg
          }
        }
      }

      if (contrastColors.darkMode) {
        contrastColors.adaptFg(element, contrastColors.getBackground(element.parentElement))
      }
    }
  },

  /**
   * sets a readable color for all texts of the element that are not readable on their background
   *
   * Works on the computed colors: they include inherited colors, color names, the colors of the stylesheets and of
   * attributes. Parents come first, as their children may inherit the new color.
   *
   * @param {Element} element
   * @param {Object} outerBg color behind the element
   */
  adaptFg: (element, outerBg) => {
    const style = getComputedStyle(element)
    const bg = contrastColors.blend(contrastColors.parseColor(style.backgroundColor), outerBg)

    if (_.some(element.childNodes, (n) => n.nodeType === Node.TEXT_NODE && n.nodeValue.trim() !== '')) {
      const readableFg = contrastColors.getReadableFg(contrastColors.parseColor(style.color), bg)
      if (readableFg) {
        element.style.color = readableFg
      }
    }

    _.forEach(element.children, (c) => {
      contrastColors.adaptFg(c, bg)
    })
  },

  /**
   * color that is visible behind the content of the element
   *
   * @param {Element|null} element
   * @return {Object}
   */
  getBackground: (element) => {
    if (!element) {
      return contrastColors.parseColor(contrastColors.darkMode ? contrastColors.darkBg : contrastColors.lightBg)
    }
    const bg = contrastColors.parseColor(getComputedStyle(element).backgroundColor)
    return bg && bg.a === 1 ? bg : contrastColors.blend(bg, contrastColors.getBackground(element.parentElement))
  },

  /**
   * @param {Object|null} fg
   * @param {Object} bg opaque color
   * @return {String|null} color to use instead of fg, null if fg is readable (or meant to be invisible)
   */
  getReadableFg: (fg, bg) => {
    if (!fg || fg.a === 0 || contrastColors.getContrast(contrastColors.blend(fg, bg), bg) >= contrastColors.minContrast) {
      return null
    }
    const contrast = (color) => contrastColors.getContrast(contrastColors.parseColor(color), bg)
    return contrast(contrastColors.lightFg) > contrast(contrastColors.darkFg) ? contrastColors.lightFg : contrastColors.darkFg
  },

  /**
   * contrast ratio of two opaque colors (WCAG 2): 1 (same color) to 21 (black / white)
   */
  getContrast: (color1, color2) => {
    const luminance = ({ r, g, b }) => {
      const [lr, lg, lb] = [r, g, b].map((v) => {
        v /= 255
        return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)
      })
      return 0.2126 * lr + 0.7152 * lg + 0.0722 * lb
    }
    const l1 = luminance(color1)
    const l2 = luminance(color2)
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05)
  },

  /**
   * @param {Object|null} color
   * @param {Object} behind opaque color
   * @return {Object} opaque color that is visible if color is painted over behind
   */
  blend: (color, behind) => {
    if (!color) {
      return behind
    }
    const mix = (c) => Math.round(color[c] * color.a + behind[c] * (1 - color.a))
    return { r: mix('r'), g: mix('g'), b: mix('b'), a: 1 }
  },

  /**
   * @param {String} color css color: hex, rgb(), rgba() or transparent
   * @return {Object|null} {r, g, b, a}, null for other values (e.g. inherit)
   */
  parseColor: (color) => {
    if (color === 'transparent') {
      return { r: 0, g: 0, b: 0, a: 0 }
    }
    const hex = color.match(/^#(?:([\da-f]{3})|([\da-f]{6}))$/i)
    if (hex) {
      const [r, g, b] = (hex[2] || hex[1].replace(/./g, '$&$&')).match(/../g).map((v) => parseInt(v, 16))
      return { r, g, b, a: 1 }
    }
    const rgb = color.match(/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,/]+([\d.]+))?\s*\)$/i)
    if (rgb) {
      const [r, g, b, a] = rgb.slice(1).map(Number)
      return { r, g, b, a: rgb[4] === undefined ? 1 : a }
    }
    return null
  },

  isTransparent: (color) => {
    return color === '' || contrastColors.parseColor(color)?.a === 0
  },

  getBrightness: (color) => {
    let r, g, b
    if (color.startsWith('#')) {
      let m = color.substr(1).match(color.length === 7 ? /(\S{2})/g : /(\S{1})/g);
      if (!m) return ''
      r = parseInt(m[0], 16)
      g = parseInt(m[1], 16)
      b = parseInt(m[2], 16)
    } else {
      let m = color.match(/(\d+)/g);
      if (!m) return ''
      r = m[0]
      g = m[1]
      b = m[2]
    }
    return ((r * 299) + (g * 587) + (b * 114)) / 1000
  }
}

export { contrastColors }

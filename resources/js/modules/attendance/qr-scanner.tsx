import { useEffect, useRef, useState } from 'react'
import jsQR from 'jsqr'
import { useTranslation } from 'react-i18next'

interface Detector {
  detect: (source: CanvasImageSource) => Promise<{ rawValue: string }[]>
}

declare global {
  interface Window {
    BarcodeDetector?: new (options: { formats: string[] }) => Detector
  }
}

/** The same code again within this time is one scan, not two. */
const REPEAT_MS = 3000

/**
 * The camera, reading QR codes: the browser's own reader where there is one,
 * otherwise jsQR on video frames. Calls onCode once per new code.
 */
export function QrScanner({
  onCode,
  className,
}: {
  onCode: (code: string) => void
  className?: string
}) {
  const { t } = useTranslation()
  const video = useRef<HTMLVideoElement>(null)
  const [problem, setProblem] = useState<string | null>(null)
  const latest = useRef(onCode)
  const noCamera = !navigator.mediaDevices?.getUserMedia

  useEffect(() => {
    latest.current = onCode
  }, [onCode])

  useEffect(() => {
    let stream: MediaStream | null = null
    let frame = 0
    let stopped = false
    const seen = new Map<string, number>()
    const canvas = document.createElement('canvas')
    const detector = window.BarcodeDetector
      ? new window.BarcodeDetector({ formats: ['qr_code'] })
      : null

    const found = (code: string) => {
      const now = Date.now()
      if ((seen.get(code) ?? 0) + REPEAT_MS > now) return
      seen.set(code, now)
      latest.current(code)
    }

    const read = async () => {
      const v = video.current
      if (stopped || !v) return
      if (v.readyState >= 2 && v.videoWidth > 0) {
        if (detector) {
          const codes = await detector.detect(v).catch(() => [])
          codes.forEach((c) => found(c.rawValue))
        } else {
          canvas.width = v.videoWidth
          canvas.height = v.videoHeight
          const ctx = canvas.getContext('2d', { willReadFrequently: true })
          if (ctx) {
            ctx.drawImage(v, 0, 0)
            const image = ctx.getImageData(0, 0, canvas.width, canvas.height)
            const code = jsQR(image.data, image.width, image.height)
            if (code) found(code.data)
          }
        }
      }
      frame = window.setTimeout(() => void read(), 200)
    }

    if (noCamera) return

    navigator.mediaDevices
      .getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then((s) => {
        if (stopped) {
          s.getTracks().forEach((track) => track.stop())
          return
        }
        stream = s
        if (video.current) {
          video.current.srcObject = s
          void video.current.play().catch(() => undefined)
        }
        void read()
      })
      .catch(() => setProblem(t('attendance.scan.cameraBlocked')))

    return () => {
      stopped = true
      window.clearTimeout(frame)
      stream?.getTracks().forEach((track) => track.stop())
    }
  }, [t, noCamera])

  if (noCamera) {
    return (
      <p className='text-sm text-destructive'>
        {t('attendance.scan.noCamera')}
      </p>
    )
  }

  if (problem) {
    return <p className='text-sm text-destructive'>{problem}</p>
  }

  return (
    <video
      ref={video}
      className={
        className ?? 'aspect-square w-full rounded-md bg-black object-cover'
      }
      muted
      playsInline
      aria-label={t('attendance.scan.camera')}
    />
  )
}

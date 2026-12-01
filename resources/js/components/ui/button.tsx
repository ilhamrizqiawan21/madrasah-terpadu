import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-[color,background-color,border-color,box-shadow,transform] duration-150 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-xs hover:bg-primary/90",
        destructive:
          "bg-destructive text-white shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40",
        outline:
          "border border-input bg-card shadow-xs hover:bg-accent hover:text-accent-foreground",
        // Aksi peringatan/keluar (mis. Mutasi keluar): kuning solid, teks gelap agar kontras.
        warning:
          "bg-accent-attention text-accent-attention-foreground shadow-xs hover:bg-accent-attention/85",
        // Aksi sekunder berwarna (mis. Cetak): tinta warna utama, tidak bersaing dengan tombol utama.
        soft:
          "border border-primary/20 bg-primary/10 text-primary shadow-xs hover:bg-primary/15",
        secondary:
          "bg-secondary text-secondary-foreground shadow-xs hover:bg-secondary/80",
        // Aksi ringan (mis. Kuitansi, Batal): teks warna utama agar tetap terbaca sebagai tombol.
        ghost: "text-primary hover:bg-primary/10 hover:text-primary",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "h-9 px-4 py-2 has-[>svg]:px-3",
        sm: "h-8 rounded-md px-3 has-[>svg]:px-2.5",
        lg: "h-10 rounded-md px-6 has-[>svg]:px-4",
        icon: "size-9",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"
  // Tombol ikon tanpa teks wajib bertooltip (standar UI 01/03). Bila tidak dibungkus Tooltip
  // (TooltipTrigger memberi `data-state`), pakai aria-label sebagai tooltip bawaan browser.
  const wrappedByTooltip = "data-state" in props
  const title =
    props.title ??
    (size === "icon" && !wrappedByTooltip ? props["aria-label"] : undefined)

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
      title={title}
    />
  )
}

export { Button, buttonVariants }
